@extends('layouts.tenant')

@section('title', 'Edit Client Group')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Groups</div>
                <h2 class="page-title">Edit Client Group</h2>
                <div class="text-secondary mt-1">{{ $record->name }} · {{ $record->group_code }}</div>
            </div>
            <div class="col-auto ms-auto">
                <a href="{{ route('clients.groups.show', $record->id) }}" class="btn btn-outline-secondary">Back to Group</a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row justify-content-center">
            <div class="col-xl-10">
                <form method="POST" action="{{ route('clients.groups.update', $record->id) }}">
                    @csrf
                    @method('PUT')
                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            <h4 class="alert-title">Please correct the following errors:</h4>
                            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h3 class="card-title">Update Group Information</h3>
                                <p class="card-subtitle">Modify the group's information and save your changes.</p>
                            </div>
                        </div>
                        <div class="card-body">
                            <h4 class="mb-3">Group Information</h4>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="branch_id" class="form-label required">Branch</label>
                                    <select id="branch_id" name="branch_id" class="form-select @error('branch_id') is-invalid @enderror" required>
                                        <option value="">Select Branch</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}" @selected((string) old('branch_id', $record->branch_id) === (string) $branch->id)>{{ $branch->name }}{{ $branch->code ? ' ('.$branch->code.')' : '' }}</option>
                                        @endforeach
                                    </select>
                                    @error('branch_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="group_code" class="form-label">Group Code</label>
                                    <input placeholder="Leave blank to keep the current code" type="text" id="group_code" name="group_code" class="form-control @error('group_code') is-invalid @enderror" value="{{ old('group_code', $record->group_code) }}" maxlength="50">
                                    @error('group_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-8">
                                    <label for="name" class="form-label required">Group Name</label>
                                    <input placeholder="e.g. Upendo Women Group" type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $record->name) }}" maxlength="255" required>
                                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label for="formed_at" class="form-label">Formation Date</label>
                                    <input type="date" id="formed_at" name="formed_at" class="form-control @error('formed_at') is-invalid @enderror" value="{{ old('formed_at', $record->formed_at?->format('Y-m-d')) }}" max="{{ now()->toDateString() }}">
                                    @error('formed_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="status" class="form-label required">Status</label>
                                    <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
                                        <option value="active" @selected(old('status', $record->status) === 'active')>Active</option>
                                        <option value="inactive" @selected(old('status', $record->status) === 'inactive')>Inactive</option>
                                    </select>
                                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-12">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea id="description" name="description" rows="4" maxlength="2000" class="form-control @error('description') is-invalid @enderror" placeholder="Describe the purpose or background of the group">{{ old('description', $record->description) }}</textarea>
                                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="alert alert-info mt-4 mb-0" role="note">
                                Institution ownership and system timestamps cannot be changed here.
                            </div>
                        </div>
                        <div class="card-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span class="text-secondary small">Fields marked with * are required.</span>
                            <div class="btn-list">
                                <a href="{{ route('clients.groups.show', $record->id) }}" class="btn btn-outline-secondary">Cancel</a>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
