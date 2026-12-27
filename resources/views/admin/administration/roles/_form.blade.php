<div class="mb-3">
    <label for="role-name" class="form-label">Role name <span class="text-danger">*</span></label>
    <input id="role-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $role?->name) }}" maxlength="60" required>
    @error('name') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
</div>
@error('permissions') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
@php($checked = old('_token') ? (array) old('permissions', []) : $granted)
<div class="row">
    @foreach (\App\Support\AdminAccess::MODULES as $module => [$label, $actions])
        <div class="col-md-6 col-xl-4 mb-3">
            <fieldset class="border rounded p-3 h-100">
                <legend class="h6 float-none w-auto mb-2">{{ $label }}</legend>
                @foreach ($actions as $action)
                    @php($permission = $module.'.'.$action)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="permissions[]" id="perm-{{ $module }}-{{ $action }}" value="{{ $permission }}" @checked(in_array($permission, $checked, true)) @disabled(! $actor->canAdmin($permission))>
                        <label class="form-check-label" for="perm-{{ $module }}-{{ $action }}">{{ ucfirst($action) }}</label>
                    </div>
                @endforeach
            </fieldset>
        </div>
    @endforeach
</div>
@include('admin.administration.users._confirm', ['id' => 'role'])
