@php($user ??= null)
@php($currentRole = old('role', $user ? ($user->isSuperAdmin() ? 'superadmin' : (string) $user->roles->first()?->id) : ''))
@error('staff') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
<div class="row">
    <div class="col-md-6 mb-3">
        <label for="staff-name" class="form-label">Name <span class="text-danger">*</span></label>
        <input id="staff-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user?->name) }}" maxlength="255" required autocomplete="off">
        @error('name') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="staff-email" class="form-label">Work email <span class="text-danger">*</span></label>
        <input id="staff-email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user?->email) }}" maxlength="255" required autocomplete="off">
        @error('email') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="staff-phone" class="form-label">Phone</label>
        <input id="staff-phone" type="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $user?->phone) }}" maxlength="20" autocomplete="off">
        @error('phone') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6 mb-3">
        <label for="staff-role" class="form-label">Role <span class="text-danger">*</span></label>
        <select id="staff-role" name="role" class="form-select @error('role') is-invalid @enderror" required>
            <option value="">Choose a role</option>
            @foreach ($roles as $id => $name)
                <option value="{{ $id }}" @selected((string) $id === $currentRole)>{{ $name }}</option>
            @endforeach
        </select>
        @error('role') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
        <small class="text-muted">Only roles whose access you hold yourself are listed.</small>
    </div>
</div>
