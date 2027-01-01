<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TransactionalMail;
use App\Models\EmailDelivery;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\OrderEmailDetails;
use App\Support\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Settings → Email → Notifications: switches, wording, preview, recipients, history and retry. */
class NotificationController extends Controller
{
    public function __construct(private NotificationTemplates $templates) {}

    public function index(): View
    {
        return view('admin.settings.email.notifications', [
            'types' => NotificationCatalog::all(),
            'templates' => $this->templates,
            'recipients' => implode(', ', $this->templates->adminRecipients()),
            'problem' => MailDelivery::problem(),
            'failed' => EmailDelivery::where('status', EmailDelivery::FAILED)->count(),
        ]);
    }

    public function edit(string $type): View
    {
        $catalog = $this->type($type);

        return view('admin.settings.email.notification', ['type' => $type, 'catalog' => $catalog, 'text' => $this->templates->text($type), 'enabled' => $this->templates->enabled($type)]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        $this->type($type);
        $data = $this->input($request, $type);
        $this->templates->save($type, $data);

        return back()->with('success', 'Wording saved.');
    }

    public function switch(Request $request, string $type): RedirectResponse
    {
        $catalog = $this->type($type);
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        if ($on && $catalog['audience'] === NotificationCatalog::ADMIN && $this->templates->adminRecipients() === []) {
            return back()->with('error', 'Add at least one admin recipient first.');
        }

        $this->templates->save($type, ['enabled' => $on ? '1' : '0']);

        return back()->with('success', $catalog['label'].($on ? ' is on. It applies to events from now on.' : ' is off.'));
    }

    public function reset(string $type): RedirectResponse
    {
        $this->type($type);
        $this->templates->save($type, ['subject' => '', 'body' => '']);

        return back()->with('success', 'The default wording is back.');
    }

    public function recipients(Request $request): RedirectResponse
    {
        $value = (string) ($request->validate(['recipients' => ['nullable', 'string', 'max:1000']])['recipients'] ?? '');
        $emails = preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY);

        if (count($emails) > 10 || array_filter($emails, fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw ValidationException::withMessages(['recipients' => 'Enter up to ten valid email addresses, separated by commas.']);
        }

        $this->templates->saveAdminRecipients(implode(', ', $emails));

        return back()->with('success', 'Admin recipients saved.');
    }

    /** The message with example values, exactly as the email layout shows it. Loaded into a sandboxed frame. */
    public function preview(Request $request, string $type): Response
    {
        $catalog = $this->type($type);
        $data = $request->isMethod('POST') ? $this->input($request, $type) : [];
        $mail = $this->example($type, $catalog, $data['subject'] ?? null, $data['body'] ?? null);

        return response($mail->render())
            ->header('Content-Security-Policy', "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox")
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test(Request $request, string $type): RedirectResponse
    {
        $catalog = $this->type($type);

        if ($problem = MailDelivery::problem()) {
            return back()->with('error', $problem);
        }

        try {
            Mail::to($request->user()->email)->send($this->example($type, $catalog)->markAsTest());
        } catch (Throwable $e) {
            Log::warning('notification.test_failed', ['exception' => $e::class]);

            return back()->with('error', 'The mail server did not accept the message.');
        }

        return back()->with('success', 'The mail server accepted an example marked [TEST] to '.$request->user()->email.'.');
    }

    public function deliveries(Request $request): View
    {
        $filters = $request->validate(['type' => ['nullable', 'string', 'max:60'], 'status' => ['nullable', 'in:'.implode(',', array_keys(EmailDelivery::LABELS))]]);

        return view('admin.settings.email.deliveries', [
            'deliveries' => EmailDelivery::query()
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->latest('id')->simplePaginate(30)->withQueryString(),
            'types' => NotificationCatalog::all(),
        ]);
    }

    public function retry(EmailDelivery $delivery): RedirectResponse
    {
        // Claimed by status, so two clicks send it once.
        $claimed = EmailDelivery::whereKey($delivery->id)->where('status', EmailDelivery::FAILED)->update(['status' => EmailDelivery::RETRYING]);

        if (! $claimed) {
            return back()->with('error', 'Only a failed message can be sent again.');
        }

        Notifier::dispatch($delivery->id);

        return back()->with('success', 'Sending it again. Reload in a moment to see the result.');
    }

    private function example(string $type, array $catalog, ?string $subject = null, ?string $body = null): TransactionalMail
    {
        $examples = array_map(fn (array $variable) => $variable[1], NotificationCatalog::VARIABLES);
        $text = $this->templates->render($type, ['site_name' => $this->templates->siteName(), 'support_email' => $this->templates->supportEmail()] + $examples, $subject, $body);

        return new TransactionalMail($text['subject'], $text['body'], $catalog['button'], url('/'), details: OrderEmailDetails::example($type));
    }

    private function type(string $type): array
    {
        return NotificationCatalog::get($type) ?? abort(404);
    }

    /** @return array{subject: string, body: string} */
    private function input(Request $request, string $type): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:'.NotificationTemplates::SUBJECT_LIMIT, 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:'.NotificationTemplates::BODY_LIMIT],
        ]);
        $problems = [];

        foreach ($data as $field => $text) {
            if (preg_match('/<\?|\{\{|\{!!|@(php|include|extends|if|foreach|verbatim)\b|<\s*\/?\s*[a-z!]/i', $text)) {
                $problems[$field] = 'Use plain text and the listed placeholders. HTML and code are not accepted.';
            } elseif ($unknown = $this->templates->unknownPlaceholders($type, $text)) {
                $problems[$field] = 'This message has no '.implode(', ', array_map(fn ($name) => '{'.$name.'}', $unknown)).'. Use the listed placeholders.';
            }
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        return $data;
    }
}
