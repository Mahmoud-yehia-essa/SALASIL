<?php

namespace App\Http\Controllers;

use App\Models\AppDistribution;
use App\Services\AppPackageParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AppDistributionController extends Controller
{
    /**
     * Admin: List all uploaded Android & iOS builds with filtering and search.
     */
    public function AllApps(Request $request)
    {
        $platform = strtolower(trim((string) $request->get('platform', 'all')));
        $search   = trim((string) $request->get('search', ''));

        $query = AppDistribution::with('uploader')->latest();

        if (in_array($platform, ['android', 'ios'], true)) {
            $query->where('platform', $platform);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('app_name', 'like', "%{$search}%")
                  ->orWhere('bundle_identifier', 'like', "%{$search}%")
                  ->orWhere('version', 'like', "%{$search}%")
                  ->orWhere('build_number', 'like', "%{$search}%")
                  ->orWhere('token', 'like', "%{$search}%")
                  ->orWhere('original_filename', 'like', "%{$search}%");
            });
        }

        $apps = $query->get();

        $totalCount     = AppDistribution::count();
        $androidCount   = AppDistribution::where('platform', 'android')->count();
        $iosCount       = AppDistribution::where('platform', 'ios')->count();
        $totalDownloads = (int) AppDistribution::sum('downloads_count');

        return view('admin.backend.app_distribution.all_apps', compact(
            'apps',
            'platform',
            'search',
            'totalCount',
            'androidCount',
            'iosCount',
            'totalDownloads'
        ));
    }

    /**
     * Admin: Show Diawi-style Upload page for APK / IPA files.
     */
    public function UploadApp()
    {
        return view('admin.backend.app_distribution.upload_app');
    }

    /**
     * Admin: Receive chunked upload (1 MB chunks) so large APKs & IPAs work even with low PHP upload_max_filesize.
     */
    public function UploadChunk(Request $request)
    {
        $request->validate([
            'upload_id'         => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{8,64}$/'],
            'chunk_index'       => ['required', 'integer', 'min:0'],
            'total_chunks'      => ['required', 'integer', 'min:1', 'max:2000'],
            'original_filename' => ['required', 'string', 'max:255'],
            'chunk'             => ['required', 'file'],
        ]);

        $uploadId         = $request->input('upload_id');
        $chunkIndex       = (int) $request->input('chunk_index');
        $totalChunks      = (int) $request->input('total_chunks');
        $originalFilename = basename($request->input('original_filename'));
        $ext              = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));

        if (!in_array($ext, ['apk', 'ipa'], true)) {
            return response()->json([
                'status'  => false,
                'message' => 'Only Android (.apk) and iOS (.ipa) application packages are supported.',
            ], 422);
        }

        $platform = $ext === 'ipa' ? 'ios' : 'android';

        // Store chunk in temporary directory
        $tempBase = storage_path('app/temp_app_chunks');
        $tempDir  = $tempBase . DIRECTORY_SEPARATOR . $uploadId;

        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        // Opportunistically clean abandoned uploads older than 6 hours on first chunk
        if ($chunkIndex === 0) {
            $this->cleanStaleChunks($tempBase);
        }

        $chunkFile = $request->file('chunk');
        $chunkFile->move($tempDir, 'chunk_' . $chunkIndex);

        // If more chunks are coming, acknowledge immediately
        if ($chunkIndex < $totalChunks - 1) {
            return response()->json([
                'status'      => true,
                'completed'   => false,
                'chunk_index' => $chunkIndex,
                'progress'    => round((($chunkIndex + 1) / $totalChunks) * 100, 1),
            ]);
        }

        // Final chunk received — verify all chunks exist
        for ($i = 0; $i < $totalChunks; $i++) {
            if (!is_file($tempDir . DIRECTORY_SEPARATOR . 'chunk_' . $i)) {
                return response()->json([
                    'status'  => false,
                    'message' => "Missing upload chunk #{$i}. Please try uploading again.",
                ], 422);
            }
        }

        // Assemble final file into public/upload/app_builds/{platform}/
        $relativeDir = 'upload/app_builds/' . $platform;
        $targetDir   = public_path($relativeDir);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $safeBase     = Str::slug(pathinfo($originalFilename, PATHINFO_FILENAME));
        $safeBase     = $safeBase !== '' ? substr($safeBase, 0, 60) : 'app';
        $storedName   = time() . '_' . Str::random(8) . '_' . $safeBase . '.' . $ext;
        $relativePath = $relativeDir . '/' . $storedName;
        $fullPath     = public_path($relativePath);

        $out = fopen($fullPath, 'wb');
        if ($out === false) {
            File::deleteDirectory($tempDir);
            return response()->json([
                'status'  => false,
                'message' => 'Failed to create destination file on server. Check directory permissions.',
            ], 500);
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = $tempDir . DIRECTORY_SEPARATOR . 'chunk_' . $i;
                $in = fopen($partPath, 'rb');
                if ($in !== false) {
                    stream_copy_to_stream($in, $out);
                    fclose($in);
                }
            }
        } finally {
            fclose($out);
            File::deleteDirectory($tempDir);
        }

        $fileSize = (int) @filesize($fullPath);

        // Auto-extract metadata (especially Info.plist for iOS .ipa!)
        $parsed = AppPackageParser::parse($fullPath, $platform);

        $manualName    = trim((string) $request->input('app_name', ''));
        $manualBundle  = trim((string) $request->input('bundle_identifier', ''));
        $manualVersion = trim((string) $request->input('version', ''));
        $manualBuild   = trim((string) $request->input('build_number', ''));
        $notes         = trim((string) $request->input('notes', ''));
        $plainPassword = trim((string) $request->input('password', ''));

        $fallbackName = pathinfo($originalFilename, PATHINFO_FILENAME);

        $app = AppDistribution::create([
            'platform'          => $platform,
            'app_name'          => $manualName !== '' ? $manualName : ($parsed['app_name'] ?: $fallbackName),
            'bundle_identifier' => $manualBundle !== '' ? $manualBundle : ($parsed['bundle_identifier'] ?: null),
            'version'           => $manualVersion !== '' ? $manualVersion : ($parsed['version'] ?: null),
            'build_number'      => $manualBuild !== '' ? $manualBuild : ($parsed['build_number'] ?: null),
            'original_filename' => $originalFilename,
            'file_path'         => $relativePath,
            'file_size'         => $fileSize,
            'notes'             => $notes !== '' ? $notes : null,
            'password'          => $plainPassword !== '' ? Hash::make($plainPassword) : null,
            'is_active'         => true,
            'downloads_count'   => 0,
            'uploaded_by'       => Auth::id(),
        ]);

        return response()->json([
            'status'    => true,
            'completed' => true,
            'message'   => 'Application uploaded successfully and installation link is ready!',
            'data'      => [
                'id'                => $app->id,
                'token'             => $app->token,
                'platform'          => $app->platform,
                'app_name'          => $app->app_name,
                'bundle_identifier' => $app->bundle_identifier,
                'version'           => $app->version,
                'build_number'      => $app->build_number,
                'formatted_size'    => $app->formatted_size,
                'share_url'         => $app->share_url,
                'download_url'      => $app->download_url,
                'manifest_url'      => $app->manifest_url,
                'has_password'      => $app->has_password,
            ],
        ]);
    }

    /**
     * Admin: Toggle link active/inactive status via AJAX.
     */
    public function ToggleStatusAjax(Request $request)
    {
        $app = AppDistribution::findOrFail($request->input('id'));
        $app->is_active = !$app->is_active;
        $app->save();

        return response()->json([
            'status'    => true,
            'is_active' => (bool) $app->is_active,
            'message'   => $app->is_active ? 'Download link enabled.' : 'Download link disabled.',
        ]);
    }

    /**
     * Admin: Permanently delete uploaded build (both file on disk and DB record).
     */
    public function DeleteApp($id)
    {
        $app = AppDistribution::findOrFail($id);

        if (!empty($app->file_path)) {
            $fullPath = public_path($app->file_path);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        $app->delete();

        $notification = [
            'message'    => 'Application build deleted permanently!',
            'alert-type' => 'success',
        ];

        return redirect()->back()->with($notification);
    }

    /**
     * Public: Diawi-style direct install landing page (/app-install/{token}).
     */
    public function ShowPublicInstall(Request $request, $token)
    {
        $app = AppDistribution::where('token', $token)->firstOrFail();

        $needsPassword = $app->has_password && !session('app_dist_unlocked_' . $app->id, false);
        $fileExists    = !empty($app->file_path) && is_file(public_path($app->file_path));

        $userAgent = (string) $request->userAgent();
        $isIos     = (bool) preg_match('/iPhone|iPad|iPod/i', $userAgent);
        $isAndroid = (bool) preg_match('/Android/i', $userAgent);
        // Detect iOS in-app browsers (WhatsApp, Chrome CriOS, Firefox FxiOS, FB, IG, etc.)
        $isIosNonSafari = $isIos && (
            preg_match('/CriOS|FxiOS|EdgiOS|OPiOS|FBAN|FBAV|Instagram|WhatsApp|Line|Snapchat|Twitter|Telegram/i', $userAgent)
            || !preg_match('/Safari/i', $userAgent)
        );

        $isHttps     = $request->isSecure();
        $manifestUrl = route('app.distribution.manifest', $app->token);
        if ($isHttps && str_starts_with($manifestUrl, 'http://')) {
            $manifestUrl = 'https://' . substr($manifestUrl, 7);
        }

        $itmsUrl = 'itms-services://?action=download-manifest&url=' . urlencode($manifestUrl);

        return view('frontend.app_distribution.install', compact(
            'app',
            'needsPassword',
            'fileExists',
            'isIos',
            'isAndroid',
            'isIosNonSafari',
            'isHttps',
            'manifestUrl',
            'itmsUrl'
        ));
    }

    /**
     * Public: Verify password for a protected build link.
     */
    public function UnlockPublicInstall(Request $request, $token)
    {
        $app = AppDistribution::where('token', $token)->firstOrFail();

        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if ($app->has_password && Hash::check($request->input('password'), $app->password)) {
            session(['app_dist_unlocked_' . $app->id => true]);
            return redirect()->route('app.distribution.public', $app->token);
        }

        return redirect()
            ->route('app.distribution.public', $app->token)
            ->withErrors(['password' => 'Incorrect password. Please try again.']);
    }

    /**
     * Public: Apple Over-The-Air (OTA) manifest.plist XML for iOS direct installation.
     */
    public function ServeManifestPlist(Request $request, $token)
    {
        $app = AppDistribution::where('token', $token)
            ->where('platform', 'ios')
            ->firstOrFail();

        if (!$app->is_active || !is_file(public_path($app->file_path))) {
            abort(404, 'Application build is no longer available.');
        }

        $downloadUrl = route('app.distribution.download', $app->token);
        if ($request->isSecure() && str_starts_with($downloadUrl, 'http://')) {
            $downloadUrl = 'https://' . substr($downloadUrl, 7);
        }

        $bundleId      = $app->bundle_identifier ?: 'com.salasil.app';
        $bundleVersion = $app->version ?: '1.0.0';
        $title         = $app->app_name ?: 'SALASIL App';

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $plistXml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>items</key>
    <array>
        <dict>
            <key>assets</key>
            <array>
                <dict>
                    <key>kind</key>
                    <string>software-package</string>
                    <key>url</key>
                    <string>{$esc($downloadUrl)}</string>
                </dict>
            </array>
            <key>metadata</key>
            <dict>
                <key>bundle-identifier</key>
                <string>{$esc($bundleId)}</string>
                <key>bundle-version</key>
                <string>{$esc($bundleVersion)}</string>
                <key>kind</key>
                <string>software</string>
                <key>title</key>
                <string>{$esc($title)}</string>
            </dict>
        </dict>
    </array>
</dict>
</plist>
XML;

        return response($plistXml, 200, [
            'Content-Type'  => 'application/xml; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Public: Direct download endpoint for .apk (Android) and .ipa (iOS) with download counter.
     */
    public function DownloadApp(Request $request, $token)
    {
        $app = AppDistribution::where('token', $token)->firstOrFail();

        if (!$app->is_active) {
            abort(403, 'This application link has been disabled.');
        }

        $fullPath = public_path($app->file_path);
        if (!is_file($fullPath)) {
            abort(404, 'Application file not found on server.');
        }

        $app->increment('downloads_count');

        $ext         = $app->platform === 'ios' ? 'ipa' : 'apk';
        $contentType = $app->platform === 'ios'
            ? 'application/octet-stream'
            : 'application/vnd.android.package-archive';

        $cleanName = Str::slug($app->app_name ?: 'app', '_');
        if ($app->version) {
            $cleanName .= '_v' . preg_replace('/[^a-zA-Z0-9._-]/', '', $app->version);
        }
        $downloadName = ($cleanName !== '' ? $cleanName : 'app') . '.' . $ext;

        return response()->download($fullPath, $downloadName, [
            'Content-Type'  => $contentType,
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    /**
     * Clean up abandoned temp chunk directories older than 6 hours.
     */
    protected function cleanStaleChunks(string $tempBase): void
    {
        if (!is_dir($tempBase)) {
            return;
        }
        $cutoff = time() - (6 * 3600);
        foreach (scandir($tempBase) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $tempBase . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($dir) && @filemtime($dir) < $cutoff) {
                File::deleteDirectory($dir);
            }
        }
    }
}
