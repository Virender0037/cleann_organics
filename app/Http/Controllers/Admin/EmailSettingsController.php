<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TransactionalMail;
use App\Models\IntegrationAudit;
use App\Models\IntegrationSetting;
use App\Services\Integrations\IntegrationStore;
use App\Services\Mail\MailConfig;
use App\Services\Mail\SmtpDestination;
use App\Services\Mail\SmtpTransportFactory;
use App\Services\Mail\UnsafeMailServer;
use App\Support\ConfirmsAdminPassword;
use App\Support\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Settings → Email: the mail server the site sends with. Secrets are write-only; mail server answers are never shown word for word. */
class EmailSettingsController extends Controller
{
    use ConfirmsAdminPassword;

    public function __construct(private MailConfig $mail, private IntegrationStore $store) {}

    public function show(): View
    {
        $settings = $this->mail->settings();

        return view('admin.settings.email.index', [
            'settings' => $settings,
            'source' => $this->mail->source(),
            'problem' => MailDelivery::problem(),
            'passwordSaved' => filled($settings?->secret('password')),
            'relying' => $this->mail->customersRelyingOnEmail(),
            'history' => IntegrationAudit::where('integration', IntegrationSetting::EMAIL)->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, SmtpDestination $destination): RedirectResponse
    {
        $saved = filled($this->mail->settings()?->secret('password'));
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253'],
            'port' => ['required', 'integer', Rule::in(SmtpDestination::PORTS)],
            'username' => ['required', 'string', 'max:255'],
            'password' => [$saved ? 'nullable' : 'required', 'string', 'max:255'],
            'from_name' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'from_address' => ['required', 'email:rfc', 'max:255'],
            'reply_to' => ['nullable', 'email:rfc', 'max:255'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        $this->confirmAdminPassword($request);

        try {
            $destination->resolve($data['host'], (int) $data['port']);
        } catch (UnsafeMailServer $e) {
            throw ValidationException::withMessages(['host' => $e->getMessage()]);
        }

        // A saved password belongs to the server it was entered for: a changed host must never receive it.
        $before = $this->mail->settings();

        if ($saved && blank($data['password'] ?? null) && $before && strcasecmp((string) $before->option('host'), trim($data['host'])) !== 0) {
            throw ValidationException::withMessages(['password' => 'Enter the password again when you change the mail server.']);
        }

        $first = $before === null;
        $this->store->save(IntegrationSetting::EMAIL, [
            'host' => strtolower(trim($data['host'])), 'port' => (int) $data['port'], 'username' => $data['username'],
            'from_name' => $data['from_name'], 'from_address' => $data['from_address'], 'reply_to' => $data['reply_to'] ?? null,
        ], ['password' => $data['password'] ?? null], (int) $data['revision'], $first ? true : null);

        return back()->with('success', 'Email settings saved. Test the connection next.');
    }

    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'min:0']]);
        $on = (bool) $data['enabled'];

        if (! $on && $this->mail->customersRelyingOnEmail() > 0 && ! $request->boolean('confirm_lockout')) {
            throw ValidationException::withMessages(['confirm_lockout' => 'Tick the box to confirm: some customers can only get back in through a password-reset email.']);
        }

        $this->confirmAdminPassword($request);
        $this->store->save(IntegrationSetting::EMAIL, [], [], (int) $data['revision'], $on, $on ? 'enabled' : 'disabled');

        return back()->with('success', $on ? 'Email is on.' : 'Email is off. Nothing is sent, including password resets.');
    }

    /** Signs in to the saved mail server and disconnects. Sends nothing. */
    public function check(SmtpTransportFactory $smtp): RedirectResponse
    {
        $settings = $this->mail->settings();

        if (blank($settings?->option('host')) || blank($settings?->secret('password'))) {
            return back()->with('error', 'Save the mail server and password first.');
        }

        try {
            $smtp->signIn($settings->option('host'), (int) $settings->option('port'), $settings->option('username'), $settings->secret('password'));
            [$ok, $message] = [true, 'Connected: the mail server accepted the user name and password.'];
        } catch (UnsafeMailServer $e) {
            [$ok, $message] = [false, $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('email.check_failed', ['exception' => $e::class]);
            [$ok, $message] = [false, 'The mail server could not be reached, its certificate was not valid, or it refused the user name and password.'];
        }

        $this->store->recordCheck(IntegrationSetting::EMAIL, $ok, $message);

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** One message to the signed-in admin's own address: the page cannot be used to write to anyone else. */
    public function test(Request $request): RedirectResponse
    {
        if ($problem = MailDelivery::problem()) {
            return back()->with('error', $problem);
        }

        try {
            Mail::to($request->user()->email)->send(new TransactionalMail('[TEST] Email test', '[TEST] This is a test from the admin panel. If you can read it, the shop can send email.'));
        } catch (Throwable $e) {
            Log::warning('email.test_failed', ['exception' => $e::class]);
            $this->store->audit(IntegrationSetting::EMAIL, 'test_email', ['result' => 'failed']);

            return back()->with('error', 'The mail server did not accept the test message. Test the connection to find out more.');
        }

        $this->store->audit(IntegrationSetting::EMAIL, 'test_email', ['result' => 'accepted']);

        return back()->with('success', 'The mail server accepted a test message to '.$request->user()->email.'. Check the inbox and the spam folder: only its arrival proves delivery.');
    }
}
