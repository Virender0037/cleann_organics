<x-admin-layout title="Edit User">
<main id="ap-main" class="pc-container-edit">

<x-admin.not-implemented what="Editing an admin user" />

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="mb-1">Edit User</h4>
        <p class="text-muted mb-0">Update admin user</p>
    </div>

    <a href="{{ route('admin.administration.users.index') }}" class="btn btn-light">
        <i class="ph ph-arrow-left me-1"></i> Back
    </a>
</div>

<form action="#" method="POST" onsubmit="return false;">
<fieldset disabled>
@csrf
@method('PUT')

<div class="card">
    <div class="card-header"><h5>User Information</h5></div>

    <div class="card-body">
        <div class="row">

            <div class="col-md-6 mb-3">
                <label for="fld-name" class="form-label">Name</label>
                <input id="fld-name" type="text" name="name" class="form-control" value="Admin User">
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-email" class="form-label">Email</label>
                <input id="fld-email" type="email" name="email" class="form-control" value="admin@example.com">
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-role" class="form-label">Role</label>
                <select id="fld-role" name="role" class="form-select">
                    <option selected>Super Admin</option>
                    <option>Manager</option>
                    <option>Staff</option>
                </select>
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-status" class="form-label">Status</label>
                <select id="fld-status" name="status" class="form-select">
                    <option selected>Active</option>
                    <option>Inactive</option>
                </select>
            </div>

        </div>

        <div class="text-end mt-4">
            <a href="{{ route('admin.administration.users.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i> Update User
            </button>
        </div>
    </div>
</div>

</fieldset>
</form>

</main>
</x-admin-layout>