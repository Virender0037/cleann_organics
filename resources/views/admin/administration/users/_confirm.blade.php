{{-- The signed-in person's own password, asked for on every sensitive change. $id keeps the field unique on the page. --}}
<div class="mb-3">
    <label for="confirm-{{ $id }}" class="form-label">Your own password <span class="text-danger">*</span></label>
    <input id="confirm-{{ $id }}" type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password" required aria-describedby="confirm-{{ $id }}-help">
    @error('current_password') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
    <small id="confirm-{{ $id }}-help" class="text-muted">Confirms that it is really you making this change.</small>
</div>
