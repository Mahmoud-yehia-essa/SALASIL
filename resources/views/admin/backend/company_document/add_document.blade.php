@extends('admin.master_admin')
@section('admin')

<div class="row">
    <div class="col-12 col-lg-8 mx-auto">
        <div class="card border-0 shadow-lg rounded-4 p-4">
            <div class="d-flex align-items-center justify-content-between mb-4 border-bottom border-secondary border-opacity-25 pb-3">
                <h4 class="mb-0 fw-bold d-flex align-items-center gap-2">
                    <i class="bx bx-file-plus text-primary fs-3"></i>
                    <span>Add New Required Company Document</span>
                </h4>
                <a href="{{ route('all.company.documents') }}" class="btn btn-outline-secondary rounded-3 px-3">
                    <i class="bx bx-arrow-back me-1"></i> Back
                </a>
            </div>

            <form action="{{ route('store.company.document') }}" method="POST">
                @csrf

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Document Name (English) <span class="text-danger">*</span></label>
                        <input type="text" name="name_en" class="form-control rounded-3 @error('name_en') is-invalid @enderror" placeholder="e.g. Commercial Register (CR)" value="{{ old('name_en') }}" required>
                        @error('name_en')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Document Name (Arabic) <span class="text-danger">*</span></label>
                        <input type="text" name="name_ar" dir="rtl" class="form-control rounded-3 @error('name_ar') is-invalid @enderror" placeholder="Enter Arabic document name" value="{{ old('name_ar') }}" required>
                        @error('name_ar')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Document Name (Urdu) <small class="text-muted fw-normal">(Optional)</small></label>
                        <input type="text" name="name_ur" dir="rtl" class="form-control rounded-3 @error('name_ur') is-invalid @enderror" placeholder="Enter Urdu document name (optional)" value="{{ old('name_ur') }}">
                        @error('name_ur')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Description (English)</label>
                        <textarea name="description_en" class="form-control rounded-3" rows="3" placeholder="Guidelines or requirements for this document...">{{ old('description_en') }}</textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Description (Arabic)</label>
                        <textarea name="description_ar" dir="rtl" class="form-control rounded-3" rows="3" placeholder="Enter Arabic description (optional)...">{{ old('description_ar') }}</textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Description (Urdu) <small class="text-muted fw-normal">(Optional)</small></label>
                        <textarea name="description_ur" dir="rtl" class="form-control rounded-3 @error('description_ur') is-invalid @enderror" rows="3" placeholder="Enter Urdu description (optional)...">{{ old('description_ur') }}</textarea>
                        @error('description_ur')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Requirement Type in App <span class="text-danger">*</span></label>
                        <select name="is_required" class="form-select rounded-3">
                            <option value="1" selected>Required / Mandatory</option>
                            <option value="0">Optional</option>
                        </select>
                        <small class="text-muted">If marked as Mandatory, company verification cannot be completed until this document is uploaded.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Display Order</label>
                        <input type="number" name="sort_order" class="form-control rounded-3" value="{{ old('sort_order', 0) }}">
                    </div>

                    <div class="col-12 mt-3">
                        <div class="form-check form-switch fs-6">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActiveSwitch" checked>
                            <label class="form-check-label fw-semibold" for="isActiveSwitch">Activate document and show in mobile app immediately</label>
                        </div>
                    </div>

                    <div class="col-12 mt-4 pt-2 border-top border-secondary border-opacity-25 d-flex justify-content-end gap-2">
                        <a href="{{ route('all.company.documents') }}" class="btn btn-secondary rounded-3 px-4">Cancel</a>
                        <button type="submit" class="btn btn-primary rounded-3 px-4 fw-semibold">Save Document</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection
