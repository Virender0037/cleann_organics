<x-admin-layout title="Email Settings">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Email']]" />
    <x-admin.page-header title="Email Settings" subtitle="Configure SMTP and system email settings" />


    @include('admin.partials.alerts')

    <div class="alert {{ $mailProblem ? 'alert-danger' : 'alert-warning' }}" role="alert">
        <strong>The values saved on this page are not used to send email yet.</strong>
        Email is sent with the MAIL_* settings in the server's <code>.env</code> file. To test it, run <code>php artisan mail:check --to=your@address</code> on the server.
        @if ($mailProblem) <br>Email cannot be delivered at the moment: {{ $mailProblem }} @endif
    </div>

    <x-admin.form-card title="SMTP Configuration" action="{{ route('admin.settings.email.update') }}" method="PUT">
        <x-slot:actions>
            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Save Email Settings
            </button>
        </x-slot:actions>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="fld-mail-driver" class="form-label">Mail Driver</label>
                <select id="fld-mail-driver" name="mail_driver" class="form-select @error('mail_driver') is-invalid @enderror">
                    <option value="smtp" @selected(old('mail_driver', $settings['mail_driver'] ?? 'smtp') === 'smtp')>SMTP</option>
                    <option value="sendmail" @selected(old('mail_driver', $settings['mail_driver'] ?? '') === 'sendmail')>Sendmail</option>
                    <option value="mailgun" @selected(old('mail_driver', $settings['mail_driver'] ?? '') === 'mailgun')>Mailgun</option>
                </select>
                @error('mail_driver') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-smtp-host" class="form-label">SMTP Host</label>
                <input id="fld-smtp-host" type="text" name="smtp_host" class="form-control @error('smtp_host') is-invalid @enderror" value="{{ old('smtp_host', $settings['smtp_host'] ?? '') }}" placeholder="smtp.mailtrap.io">
                @error('smtp_host') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-smtp-port" class="form-label">SMTP Port</label>
                <input id="fld-smtp-port" type="text" name="smtp_port" class="form-control @error('smtp_port') is-invalid @enderror" value="{{ old('smtp_port', $settings['smtp_port'] ?? '') }}" placeholder="587">
                @error('smtp_port') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-encryption" class="form-label">Encryption</label>
                <select id="fld-encryption" name="encryption" class="form-select @error('encryption') is-invalid @enderror">
                    <option value="tls" @selected(old('encryption', $settings['encryption'] ?? 'tls') === 'tls')>TLS</option>
                    <option value="ssl" @selected(old('encryption', $settings['encryption'] ?? '') === 'ssl')>SSL</option>
                    <option value="none" @selected(old('encryption', $settings['encryption'] ?? '') === 'none')>None</option>
                </select>
                @error('encryption') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-from-email" class="form-label">From Email</label>
                <input id="fld-from-email" type="email" name="from_email" class="form-control @error('from_email') is-invalid @enderror" value="{{ old('from_email', $settings['from_email'] ?? '') }}">
                @error('from_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-smtp-username" class="form-label">SMTP Username</label>
                <input id="fld-smtp-username" type="text" name="smtp_username" class="form-control @error('smtp_username') is-invalid @enderror" value="{{ old('smtp_username', $settings['smtp_username'] ?? '') }}">
                @error('smtp_username') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-smtp-password" class="form-label">SMTP Password</label>
                <input id="fld-smtp-password" type="password" name="smtp_password" class="form-control @error('smtp_password') is-invalid @enderror" placeholder="{{ ! empty($settings['smtp_password']) ? 'Currently set — leave blank to keep' : '' }}">
                @error('smtp_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-from-name" class="form-label">From Name</label>
                <input id="fld-from-name" type="text" name="from_name" class="form-control @error('from_name') is-invalid @enderror" value="{{ old('from_name', $settings['from_name'] ?? '') }}">
                @error('from_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-reply-to-email" class="form-label">Reply To Email</label>
                <input id="fld-reply-to-email" type="email" name="reply_to_email" class="form-control @error('reply_to_email') is-invalid @enderror" value="{{ old('reply_to_email', $settings['reply_to_email'] ?? '') }}">
                @error('reply_to_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </x-admin.form-card>

</main>

</x-admin-layout>
