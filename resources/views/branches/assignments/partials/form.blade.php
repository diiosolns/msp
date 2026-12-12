<div class="card">
    <div class="card-header"><div><h3 class="card-title">{{ $editing ? 'Primary branch assignment' : 'Assignment details' }}</h3><p class="card-subtitle">{{ $editing ? 'Change the primary branch designation without rewriting assignment history.' : 'Select a user and a branch within the current institution.' }}</p></div></div>
    <div class="card-body">
        <div class="row g-4">
            @if(!$editing)
                <div class="col-md-6">
                    <label for="assign-user" class="form-label required">User</label>
                    <select id="assign-user" name="user_id" required class="form-select @error('user_id') is-invalid @enderror">
                        <option value="">Select a user</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" @selected((string)old('user_id') === (string)$user->id)>{{ $user->name }} — {{ $user->email }}</option>
                        @endforeach
                    </select>
                    <div class="form-hint">Only active institution members are listed.</div>
                    @error('user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="assign-branch" class="form-label required">Branch</label>
                    <select id="assign-branch" name="branch_id" required class="form-select @error('branch_id') is-invalid @enderror">
                        <option value="">Select a branch</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string)old('branch_id', request()->query('branch_id')) === (string)$branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                        @endforeach
                    </select>
                    <div class="form-hint">The same user cannot have duplicate active assignments to one branch.</div>
                    @error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @else
                <div class="col-md-6">
                    <label class="form-label">User</label>
                    <input class="form-control" value="{{ $assignment->user?->name ?? 'User #'.$assignment->user_id }}" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Branch</label>
                    <input class="form-control" value="{{ $assignment->branch?->name ?? 'Branch #'.$assignment->branch_id }}" readonly>
                </div>
            @endif
            <div class="col-12">
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_primary" value="1" @checked((bool)old('is_primary',$editing ? $assignment->is_primary : false))>
                    <span class="form-check-label">Set as primary branch</span>
                </label>
                <div class="form-hint">Each user with active assignments must have exactly one primary branch. The first assignment becomes primary automatically.</div>
                @error('is_primary')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2">
        <a href="{{ route('branches.assignments.index') }}" class="btn">Cancel</a>
        <button type="submit" class="btn btn-primary">{{ $editing ? 'Save primary status' : 'Assign user' }}</button>
    </div>
</div>
