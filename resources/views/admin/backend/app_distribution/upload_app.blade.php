@extends('admin.master_admin')
@section('admin')

<style>
:root {
    --ota-cyan:       #06B6D4;
    --ota-cyan-light: #38BDF8;
    --ota-android:    #10B981;
    --ota-ios:        #38BDF8;
    --ota-border:     rgba(255,255,255,0.09);
}

.ota-card {
    background: linear-gradient(135deg, rgba(30,41,59,0.95) 0%, rgba(15,23,42,0.98) 100%);
    border: 1px solid var(--ota-border);
    border-radius: 20px;
    padding: 28px;
    box-shadow: 0 20px 50px rgba(0,0,0,0.3);
}

.ota-dropzone {
    border: 2px dashed rgba(6,182,212,0.45);
    border-radius: 18px;
    background: rgba(6,182,212,0.04);
    padding: 46px 24px;
    text-align: center;
    cursor: pointer;
    transition: all 0.25s ease;
    position: relative;
}
.ota-dropzone:hover,
.ota-dropzone.drag-over {
    border-color: #38BDF8;
    background: rgba(6,182,212,0.11);
    transform: translateY(-2px);
}
.ota-dropzone.has-file {
    border-style: solid;
    border-color: #10B981;
    background: rgba(16,185,129,0.07);
}
.ota-dropzone-icon {
    width: 72px;
    height: 72px;
    border-radius: 20px;
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, rgba(6,182,212,0.22), rgba(56,189,248,0.12));
    color: #38BDF8;
    font-size: 36px;
}

.platform-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 50px;
    font-size: 0.82rem;
    font-weight: 700;
}
.platform-pill.android {
    background: rgba(16,185,129,0.16);
    color: #34D399;
    border: 1px solid rgba(16,185,129,0.38);
}
.platform-pill.ios {
    background: rgba(56,189,248,0.16);
    color: #38BDF8;
    border: 1px solid rgba(56,189,248,0.38);
}

.ota-card .form-label {
    font-size: 0.82rem;
    font-weight: 700;
    color: #CBD5E1;
    margin-bottom: 6px;
}
.ota-card .form-control,
.ota-card .form-select {
    background: rgba(255,255,255,0.05) !important;
    border: 1px solid rgba(255,255,255,0.12) !important;
    color: #F8FAFC !important;
    border-radius: 12px !important;
    padding: 10px 14px !important;
}
.ota-card .form-control:focus {
    border-color: var(--ota-cyan) !important;
    box-shadow: 0 0 0 3px rgba(6,182,212,0.18) !important;
}
.ota-card .form-control::placeholder {
    color: #64748B !important;
}

.ota-progress-box {
    background: rgba(15,23,42,0.7);
    border: 1px solid rgba(6,182,212,0.28);
    border-radius: 16px;
    padding: 20px;
}

.ota-result-box {
    background: linear-gradient(135deg, rgba(16,185,129,0.12) 0%, rgba(6,182,212,0.08) 100%);
    border: 1.5px solid rgba(16,185,129,0.4);
    border-radius: 20px;
    padding: 26px;
}

.ota-qr-box {
    background: #FFFFFF;
    padding: 12px;
    border-radius: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 10px 25px rgba(0,0,0,0.25);
}

.ota-info-tip {
    background: rgba(56,189,248,0.08);
    border: 1px solid rgba(56,189,248,0.22);
    border-radius: 14px;
    padding: 16px 18px;
    color: #CBD5E1;
    font-size: 0.85rem;
}

/* Light Mode Overrides */
html.light-theme .ota-card {
    background: #FFFFFF !important;
    border-color: #E2E8F0 !important;
    box-shadow: 0 15px 40px rgba(0,0,0,0.05) !important;
}
html.light-theme .ota-card .form-label { color: #334155 !important; }
html.light-theme .ota-card .form-control {
    background: #F8FAFC !important;
    border-color: #CBD5E1 !important;
    color: #0F172A !important;
}
html.light-theme .ota-dropzone {
    background: #F0F9FF !important;
    border-color: #38BDF8 !important;
}
html.light-theme .ota-dropzone.has-file {
    background: #ECFDF5 !important;
    border-color: #10B981 !important;
}
html.light-theme .ota-progress-box {
    background: #F8FAFC !important;
    border-color: #CBD5E1 !important;
}
html.light-theme .ota-info-tip {
    background: #F0F9FF !important;
    border-color: #BAE6FD !important;
    color: #334155 !important;
}
html.light-theme .ota-result-box {
    background: #ECFDF5 !important;
    border-color: #34D399 !important;
}
</style>

{{-- Page Header --}}
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 pb-2 border-bottom border-secondary border-opacity-25 gap-3">
    <div>
        <h3 class="fw-bold mb-1 header-title">
            <i class="bx bx-cloud-upload text-info me-2"></i>Upload Mobile App (Android & iOS)
        </h3>
        <p class="text-muted mb-0 small">Upload .APK or .IPA packages to generate instant over-the-air (OTA) shareable install links & QR codes — Diawi style.</p>
    </div>
    <a href="{{ route('all.app.distributions') }}" class="btn btn-outline-info rounded-pill px-4 fw-semibold">
        <i class="bx bx-list-ul me-1"></i> All Uploaded Apps
    </a>
</div>

<div class="row g-4">
    {{-- Main Upload Column --}}
    <div class="col-lg-8">
        <div class="ota-card">
            <form id="otaUploadForm" onsubmit="return false;">
                @csrf

                {{-- Drag & Drop Zone --}}
                <div id="otaDropzone" class="ota-dropzone mb-4">
                    <input type="file" id="appFileInput" accept=".apk,.ipa" class="d-none">
                    <div class="ota-dropzone-icon" id="dropzoneIcon">
                        <i class="bx bx-cloud-upload"></i>
                    </div>
                    <h5 class="fw-bold mb-2" id="dropzoneTitle">Drop your .APK or .IPA file here</h5>
                    <p class="text-muted small mb-3" id="dropzoneSubtitle">
                        or click to browse from your computer — supports large builds with chunked upload
                    </p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap" id="platformBadgesDefault">
                        <span class="platform-pill android"><i class="bx bxl-android fs-5"></i> Android (.apk)</span>
                        <span class="platform-pill ios"><i class="bx bxl-apple fs-5"></i> iOS (.ipa)</span>
                    </div>
                    <div id="selectedFileSummary" class="d-none mt-3"></div>
                </div>

                {{-- Optional Metadata Fields --}}
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label">App Name <span class="text-muted fw-normal">(optional — auto-detected for iOS)</span></label>
                        <input type="text" id="appNameInput" class="form-control" placeholder="e.g. Salasil Driver">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Bundle / Package ID <span class="text-muted fw-normal">(auto-extracted for .ipa)</span></label>
                        <input type="text" id="bundleIdInput" class="form-control" placeholder="e.g. com.salasil.driver">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Version <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" id="versionInput" class="form-control" placeholder="e.g. 1.2.0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Build Number <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" id="buildNumberInput" class="form-control" placeholder="e.g. 24">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Password Protection <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" id="passwordInput" class="form-control" placeholder="Leave empty for public">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Release Notes / Tester Instructions <span class="text-muted fw-normal">(optional)</span></label>
                        <textarea id="notesInput" class="form-control" rows="3" placeholder="What's new in this build or instructions for testers..."></textarea>
                    </div>
                </div>

                {{-- Upload Progress Box --}}
                <div id="uploadProgressBox" class="ota-progress-box mb-4 d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold small" id="uploadStatusLabel">
                            <i class="bx bx-loader-alt bx-spin text-info me-1"></i> Uploading build...
                        </span>
                        <span class="fw-bold text-info" id="uploadPercentText">0%</span>
                    </div>
                    <div class="progress rounded-pill" style="height: 12px; background: rgba(255,255,255,0.08);">
                        <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-info" role="progressbar" style="width: 0%;"></div>
                    </div>
                    <div class="d-flex justify-content-between mt-2 small text-muted">
                        <span id="uploadBytesText">0 MB / 0 MB</span>
                        <span id="uploadSpeedText">Preparing...</span>
                    </div>
                </div>

                {{-- Error Alert --}}
                <div id="uploadErrorBox" class="alert alert-danger rounded-3 d-none mb-4"></div>

                {{-- Submit Button --}}
                <div class="d-flex flex-wrap gap-3 align-items-center">
                    <button type="button" id="startUploadBtn" class="btn btn-info text-white fw-bold px-4 py-2 rounded-pill shadow-sm" disabled>
                        <i class="bx bx-upload me-1"></i> Upload & Generate Install Link
                    </button>
                    <button type="button" id="resetUploadBtn" class="btn btn-outline-secondary rounded-pill px-4 d-none">
                        <i class="bx bx-reset me-1"></i> Choose Another File
                    </button>
                </div>
            </form>

            {{-- Success Result Box (Diawi-style generated link + QR code) --}}
            <div id="uploadResultBox" class="ota-result-box mt-4 d-none">
                <div class="row g-4 align-items-center">
                    <div class="col-md-8">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bx bxs-check-circle text-success fs-3"></i>
                            <h5 class="fw-bold mb-0">Build Ready for Distribution!</h5>
                        </div>
                        <p class="text-muted small mb-3" id="resultMetaSummary"></p>

                        <label class="form-label small fw-bold text-uppercase mb-1">Direct Shareable Install Link</label>
                        <div class="input-group mb-3">
                            <input type="text" id="resultShareLink" class="form-control fw-semibold" readonly>
                            <button type="button" id="copyResultLinkBtn" class="btn btn-success px-3 fw-bold">
                                <i class="bx bx-copy me-1"></i> Copy
                            </button>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="#" id="openResultLinkBtn" target="_blank" class="btn btn-info text-white btn-sm rounded-pill px-3 fw-semibold">
                                <i class="bx bx-link-external me-1"></i> Open Install Page
                            </a>
                            <a href="#" id="whatsappResultLinkBtn" target="_blank" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                                <i class="bx bxl-whatsapp me-1"></i> Send via WhatsApp
                            </a>
                            <a href="{{ route('all.app.distributions') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold">
                                <i class="bx bx-list-ul me-1"></i> View All Builds
                            </a>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <div class="ota-qr-box mb-2" id="resultQrContainer"></div>
                        <div class="small text-muted fw-semibold">Scan with Phone Camera</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Side Guide Column --}}
    <div class="col-lg-4">
        <div class="ota-card h-100">
            <h5 class="fw-bold mb-3"><i class="bx bx-info-circle text-info me-2"></i>How OTA Distribution Works</h5>

            <div class="ota-info-tip mb-3">
                <div class="fw-bold mb-1 text-success"><i class="bx bxl-android me-1"></i> Android (.apk)</div>
                <p class="mb-0 small">
                    Upload any signed <code>.apk</code> file. Anyone with the generated link or QR code can download and install it directly on their Android device.
                </p>
            </div>

            <div class="ota-info-tip mb-3">
                <div class="fw-bold mb-1 text-info"><i class="bx bxl-apple me-1"></i> iOS (.ipa)</div>
                <p class="mb-0 small">
                    The system automatically parses <code>Info.plist</code> inside the <code>.ipa</code> to extract the App Name, Bundle ID, and Version, then generates a valid Apple <code>manifest.plist</code> for one-tap Safari OTA installation (<code>itms-services://</code>).
                </p>
            </div>

            <div class="ota-info-tip">
                <div class="fw-bold mb-1 text-warning"><i class="bx bx-shield-quarter me-1"></i> iOS Requirements</div>
                <ul class="mb-0 ps-3 small">
                    <li class="mb-1">Apple requires <strong>HTTPS</strong> for OTA installation (works automatically on live <code>https://salasil.info</code>).</li>
                    <li class="mb-1">Testers must open the link in <strong>Safari</strong> on iPhone/iPad.</li>
                    <li>The <code>.ipa</code> must be signed with an <strong>Ad-Hoc</strong> (tester UDID registered) or <strong>Enterprise</strong> provisioning profile.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const dropzone       = document.getElementById('otaDropzone');
    const fileInput      = document.getElementById('appFileInput');
    const startBtn       = document.getElementById('startUploadBtn');
    const resetBtn       = document.getElementById('resetUploadBtn');
    const progressBox    = document.getElementById('uploadProgressBox');
    const progressBar    = document.getElementById('uploadProgressBar');
    const percentText    = document.getElementById('uploadPercentText');
    const statusLabel    = document.getElementById('uploadStatusLabel');
    const bytesText      = document.getElementById('uploadBytesText');
    const speedText      = document.getElementById('uploadSpeedText');
    const errorBox       = document.getElementById('uploadErrorBox');
    const resultBox      = document.getElementById('uploadResultBox');
    const selectedSummary = document.getElementById('selectedFileSummary');
    const defaultBadges  = document.getElementById('platformBadgesDefault');
    const dropzoneTitle  = document.getElementById('dropzoneTitle');
    const dropzoneSub    = document.getElementById('dropzoneSubtitle');
    const dropzoneIcon   = document.getElementById('dropzoneIcon');

    let selectedFile = null;
    let isUploading  = false;

    const CHUNK_SIZE = 1024 * 1024; // 1 MB per chunk — safe even under PHP upload_max_filesize=2M
    const UPLOAD_URL = "{{ route('upload.app.distribution.chunk') }}";
    const CSRF_TOKEN = "{{ csrf_token() }}";

    function formatBytes(bytes) {
        if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
        if (bytes >= 1048576)    return (bytes / 1048576).toFixed(2) + ' MB';
        if (bytes >= 1024)       return (bytes / 1024).toFixed(1) + ' KB';
        return bytes + ' B';
    }

    function showError(msg) {
        errorBox.textContent = msg;
        errorBox.classList.remove('d-none');
    }

    function hideError() {
        errorBox.classList.add('d-none');
        errorBox.textContent = '';
    }

    function handleFileSelection(file) {
        hideError();
        resultBox.classList.add('d-none');

        if (!file) return;

        const name = file.name || '';
        const ext  = name.split('.').pop().toLowerCase();

        if (ext !== 'apk' && ext !== 'ipa') {
            showError('Invalid file format. Please select an Android (.apk) or iOS (.ipa) file.');
            return;
        }

        selectedFile = file;
        const isIos = ext === 'ipa';

        dropzone.classList.add('has-file');
        dropzoneIcon.innerHTML = isIos
            ? '<i class="bx bxl-apple" style="color:#38BDF8;"></i>'
            : '<i class="bx bxl-android" style="color:#34D399;"></i>';
        dropzoneTitle.textContent = name;
        dropzoneSub.textContent   = 'File ready to upload (' + formatBytes(file.size) + ')';
        defaultBadges.classList.add('d-none');

        selectedSummary.classList.remove('d-none');
        selectedSummary.innerHTML = isIos
            ? '<span class="platform-pill ios"><i class="bx bxl-apple fs-5"></i> Detected Platform: iOS (.ipa)</span>'
            : '<span class="platform-pill android"><i class="bx bxl-android fs-5"></i> Detected Platform: Android (.apk)</span>';

        startBtn.disabled = false;
        resetBtn.classList.remove('d-none');
    }

    dropzone.addEventListener('click', function () {
        if (!isUploading) fileInput.click();
    });

    fileInput.addEventListener('change', function (e) {
        if (e.target.files && e.target.files.length > 0) {
            handleFileSelection(e.target.files[0]);
        }
    });

    ['dragenter', 'dragover'].forEach(evt => {
        dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (!isUploading) dropzone.classList.add('drag-over');
        });
    });

    ['dragleave', 'drop'].forEach(evt => {
        dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('drag-over');
        });
    });

    dropzone.addEventListener('drop', function (e) {
        if (isUploading) return;
        const files = e.dataTransfer.files;
        if (files && files.length > 0) {
            handleFileSelection(files[0]);
        }
    });

    resetBtn.addEventListener('click', function () {
        if (isUploading) return;
        selectedFile = null;
        fileInput.value = '';
        dropzone.classList.remove('has-file');
        dropzoneIcon.innerHTML = '<i class="bx bx-cloud-upload"></i>';
        dropzoneTitle.textContent = 'Drop your .APK or .IPA file here';
        dropzoneSub.textContent   = 'or click to browse from your computer — supports large builds with chunked upload';
        defaultBadges.classList.remove('d-none');
        selectedSummary.classList.add('d-none');
        progressBox.classList.add('d-none');
        resultBox.classList.add('d-none');
        hideError();
        startBtn.disabled = true;
        resetBtn.classList.add('d-none');
    });

    startBtn.addEventListener('click', async function () {
        if (!selectedFile || isUploading) return;

        isUploading = true;
        hideError();
        resultBox.classList.add('d-none');
        progressBox.classList.remove('d-none');
        startBtn.disabled = true;
        resetBtn.disabled = true;

        const uploadId    = 'up_' + Date.now() + '_' + Math.random().toString(36).substring(2, 10);
        const totalChunks = Math.max(1, Math.ceil(selectedFile.size / CHUNK_SIZE));
        const startedAt   = Date.now();

        progressBar.style.width = '0%';
        percentText.textContent = '0%';
        statusLabel.innerHTML   = '<i class="bx bx-loader-alt bx-spin text-info me-1"></i> Uploading build in chunks...';
        bytesText.textContent   = '0 MB / ' + formatBytes(selectedFile.size);

        try {
            let finalResponse = null;

            for (let chunkIndex = 0; chunkIndex < totalChunks; chunkIndex++) {
                const start = chunkIndex * CHUNK_SIZE;
                const end   = Math.min(start + CHUNK_SIZE, selectedFile.size);
                const blob  = selectedFile.slice(start, end);

                const formData = new FormData();
                formData.append('_token', CSRF_TOKEN);
                formData.append('upload_id', uploadId);
                formData.append('chunk_index', String(chunkIndex));
                formData.append('total_chunks', String(totalChunks));
                formData.append('original_filename', selectedFile.name);
                formData.append('chunk', blob, 'chunk_' + chunkIndex);

                // Attach metadata on final chunk
                if (chunkIndex === totalChunks - 1) {
                    statusLabel.innerHTML = '<i class="bx bx-cog bx-spin text-info me-1"></i> Finalizing package & extracting metadata...';
                    formData.append('app_name', document.getElementById('appNameInput').value.trim());
                    formData.append('bundle_identifier', document.getElementById('bundleIdInput').value.trim());
                    formData.append('version', document.getElementById('versionInput').value.trim());
                    formData.append('build_number', document.getElementById('buildNumberInput').value.trim());
                    formData.append('password', document.getElementById('passwordInput').value.trim());
                    formData.append('notes', document.getElementById('notesInput').value.trim());
                }

                const resp = await fetch(UPLOAD_URL, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });

                const json = await resp.json().catch(() => null);

                if (!resp.ok || !json || !json.status) {
                    const errMsg = (json && json.message) ? json.message : ('Upload failed with status ' + resp.status);
                    throw new Error(errMsg);
                }

                const uploadedBytes = end;
                const pct = Math.min(100, Math.round((uploadedBytes / selectedFile.size) * 100));
                const elapsedSec = Math.max(0.2, (Date.now() - startedAt) / 1000);
                const speedBps = uploadedBytes / elapsedSec;

                progressBar.style.width = pct + '%';
                percentText.textContent = pct + '%';
                bytesText.textContent   = formatBytes(uploadedBytes) + ' / ' + formatBytes(selectedFile.size);
                speedText.textContent   = formatBytes(speedBps) + '/s (Chunk ' + (chunkIndex + 1) + '/' + totalChunks + ')';

                if (json.completed) {
                    finalResponse = json;
                }
            }

            if (finalResponse && finalResponse.data) {
                const app = finalResponse.data;
                statusLabel.innerHTML = '<i class="bx bx-check-circle text-success me-1"></i> Upload complete!';
                progressBar.classList.remove('progress-bar-animated', 'bg-info');
                progressBar.classList.add('bg-success');

                const metaParts = [
                    app.app_name,
                    app.platform === 'ios' ? 'iOS (.ipa)' : 'Android (.apk)',
                    app.version ? ('v' + app.version + (app.build_number ? ' (' + app.build_number + ')' : '')) : null,
                    app.bundle_identifier ? app.bundle_identifier : null,
                    app.formatted_size
                ].filter(Boolean);

                document.getElementById('resultMetaSummary').textContent = metaParts.join(' • ');
                document.getElementById('resultShareLink').value = app.share_url;
                document.getElementById('openResultLinkBtn').href = app.share_url;
                const waText = encodeURIComponent('Install ' + app.app_name + ' (' + app.platform.toUpperCase() + '): ' + app.share_url);
                document.getElementById('whatsappResultLinkBtn').href = 'https://wa.me/?text=' + waText;

                const qrContainer = document.getElementById('resultQrContainer');
                qrContainer.innerHTML = '';
                if (typeof QRCode !== 'undefined') {
                    new QRCode(qrContainer, {
                        text: app.share_url,
                        width: 148,
                        height: 148,
                        colorDark: '#0F172A',
                        colorLight: '#FFFFFF',
                        correctLevel: QRCode.CorrectLevel.M
                    });
                }

                resultBox.classList.remove('d-none');
                if (typeof toastr !== 'undefined') {
                    toastr.success('App uploaded! Direct install link is ready.');
                }
            }
        } catch (err) {
            showError(err.message || 'An unexpected error occurred during upload.');
            progressBar.classList.remove('progress-bar-animated', 'bg-info');
            progressBar.classList.add('bg-danger');
            statusLabel.innerHTML = '<i class="bx bx-error-circle text-danger me-1"></i> Upload failed';
        } finally {
            isUploading = false;
            startBtn.disabled = false;
            resetBtn.disabled = false;
        }
    });

    document.getElementById('copyResultLinkBtn').addEventListener('click', function () {
        const input = document.getElementById('resultShareLink');
        if (!input.value) return;
        navigator.clipboard.writeText(input.value).then(() => {
            const btn = this;
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="bx bx-check me-1"></i> Copied!';
            if (typeof toastr !== 'undefined') toastr.success('Install link copied to clipboard!');
            setTimeout(() => { btn.innerHTML = orig; }, 2000);
        });
    });
});
</script>

@endsection
