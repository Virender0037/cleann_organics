<x-admin-layout :title="$catalog['label']">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Email', 'url' => route('admin.settings.email.index')], ['label' => 'Notifications', 'url' => route('admin.settings.email.notifications.index')], ['label' => $catalog['label']]]" />
    <x-admin.page-header :title="$catalog['label']" :subtitle="($catalog['audience'] === 'admin' ? 'Sent to admins' : 'Sent to the customer').' · '.($enabled ? 'On' : 'Off')" />
    @include('admin.partials.alerts')

    <div class="row">
        <div class="col-xl-6">
            <x-admin.form-card title="Wording" :action="route('admin.settings.email.notifications.update', $type)" method="PUT">
                <div class="mb-3">
                    <label for="subject" class="form-label">Subject</label>
                    <input id="subject" name="subject" class="form-control @error('subject') is-invalid @enderror" value="{{ old('subject', $text['subject']) }}" maxlength="150" required data-template-field>
                    @error('subject') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label for="body" class="form-label">Message</label>
                    <textarea id="body" name="body" class="form-control @error('body') is-invalid @enderror" rows="11" maxlength="4000" required data-template-field aria-describedby="body-help">{{ old('body', $text['body']) }}</textarea>
                    @error('body') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    <small id="body-help" class="text-muted">Plain text. Leave an empty line between paragraphs. The button and the shop's logo are added for you.</small>
                </div>
                <p class="form-label mb-1" id="placeholders-label">Placeholders you can use</p>
                <ul class="list-unstyled small" aria-labelledby="placeholders-label">
                    @foreach ($catalog['variables'] as $name)<li><code>{{ '{'.$name.'}' }}</code> {{ \App\Services\Notifications\NotificationCatalog::VARIABLES[$name][0] }}</li>@endforeach
                </ul>
                <x-slot:actions><button type="submit" class="btn btn-primary">Save wording</button></x-slot:actions>
            </x-admin.form-card>
            <div class="d-flex flex-wrap gap-2 mb-4">
                @adminroute('admin.settings.email.notifications.test')<form method="POST" action="{{ route('admin.settings.email.notifications.test', $type) }}">@csrf<button type="submit" class="btn btn-light-secondary">Send an example to {{ auth()->user()->email }}</button></form>@endadminroute
                @if ($text['customised'])
                    @adminroute('admin.settings.email.notifications.reset')<form method="POST" action="{{ route('admin.settings.email.notifications.reset', $type) }}" data-confirm="Replace your wording with the default?">@csrf<button type="submit" class="btn btn-outline-danger">Back to the default wording</button></form>@endadminroute
                @endif
            </div>
        </div>
        @adminroute('admin.settings.email.notifications.preview')
        <div class="col-xl-6">
            <section class="card"><div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                    <h2 class="h5 mb-0">Preview</h2>
                    <div class="btn-group" role="group" aria-label="Preview width">
                        <button type="button" class="btn btn-sm btn-light-secondary active" data-preview-width="100%" aria-pressed="true">Desktop</button>
                        <button type="button" class="btn btn-sm btn-light-secondary" data-preview-width="360px" aria-pressed="false">Mobile</button>
                    </div>
                </div>
                <iframe name="mail-preview" title="Preview with example values" sandbox src="{{ route('admin.settings.email.notifications.preview', $type) }}" style="width:100%;height:560px;border:1px solid var(--bs-border-color,#dfe3e8);border-radius:6px;background:#fff;display:block;margin:0 auto" data-preview-frame></iframe>
                <form method="POST" action="{{ route('admin.settings.email.notifications.preview', $type) }}" target="mail-preview" class="mt-3" data-preview-form>
                    @csrf
                    <input type="hidden" name="subject"><input type="hidden" name="body">
                    <button type="submit" class="btn btn-light-secondary">Preview what I typed</button>
                    <small class="text-muted d-block mt-1">Shows example values. Nothing is saved.</small>
                </form>
            </div></section>
        </div>
        @endadminroute
    </div>
</main>
<script>
(() => {
    const frame = document.querySelector('[data-preview-frame]'), form = document.querySelector('[data-preview-form]');
    if (!frame) return;
    document.querySelectorAll('[data-preview-width]').forEach((button, _, all) => button.addEventListener('click', () => {
        frame.style.width = button.dataset.previewWidth;
        all.forEach((other) => { other.classList.toggle('active', other === button); other.setAttribute('aria-pressed', String(other === button)); });
    }));
    form.addEventListener('submit', () => ['subject', 'body'].forEach((name) => { form.elements[name].value = document.getElementById(name).value; }));
})();
</script>
</x-admin-layout>
