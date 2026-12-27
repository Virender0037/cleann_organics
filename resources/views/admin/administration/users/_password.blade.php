<div class="row">
    <div class="col-md-6 mb-3">
        <label for="staff-password" class="form-label">New password for this person <span class="text-danger">*</span></label>
        <input id="staff-password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
        @error('password') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="staff-password-again" class="form-label">Repeat it <span class="text-danger">*</span></label>
        <input id="staff-password-again" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
    </div>
</div>
