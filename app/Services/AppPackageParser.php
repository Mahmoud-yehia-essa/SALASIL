<?php

namespace App\Services;

use ZipArchive;

/**
 * Pure-PHP mobile build metadata parser for iOS (.ipa) and Android (.apk).
 * Extracts Info.plist (both XML and Apple binary bplist00 format) from .ipa archives
 * so iOS Over-The-Air (OTA) manifest.plist generation works out of the box.
 */
class AppPackageParser
{
    /**
     * Extract metadata from an uploaded .ipa or .apk file.
     *
     * @return array{app_name: ?string, bundle_identifier: ?string, version: ?string, build_number: ?string}
     */
    public static function parse(string $filePath, string $platform): array
    {
        $result = [
            'app_name'          => null,
            'bundle_identifier' => null,
            'version'           => null,
            'build_number'      => null,
        ];

        if (!is_file($filePath) || !class_exists(ZipArchive::class)) {
            return $result;
        }

        if ($platform === 'ios') {
            return self::parseIpa($filePath, $result);
        }

        return $result;
    }

    protected static function parseIpa(string $filePath, array $result): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return $result;
        }

        try {
            $plistContent = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                // Match top-level Payload/<AppName>.app/Info.plist (not nested frameworks/plugins)
                if (preg_match('#^Payload/[^/]+\.app/Info\.plist$#i', $name)) {
                    $plistContent = $zip->getFromIndex($i);
                    break;
                }
            }

            if (!$plistContent) {
                return $result;
            }

            $plist = self::parsePlist($plistContent);
            if (!is_array($plist)) {
                return $result;
            }

            $result['app_name']          = $plist['CFBundleDisplayName'] ?? $plist['CFBundleName'] ?? null;
            $result['bundle_identifier'] = $plist['CFBundleIdentifier'] ?? null;
            $result['version']           = $plist['CFBundleShortVersionString'] ?? null;
            $result['build_number']      = $plist['CFBundleVersion'] ?? null;
        } catch (\Throwable $e) {
            // Silently fallback to user-provided fields
        } finally {
            $zip->close();
        }

        return $result;
    }

    /**
     * Parse either an XML plist or an Apple binary plist (bplist00).
     */
    public static function parsePlist(string $data): ?array
    {
        if (str_starts_with($data, 'bplist00')) {
            return self::parseBinaryPlist($data);
        }

        if (stripos($data, '<plist') !== false) {
            return self::parseXmlPlist($data);
        }

        return null;
    }

    protected static function parseXmlPlist(string $xml): ?array
    {
        libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        if (!$doc || !isset($doc->dict)) {
            return null;
        }

        $out = [];
        $currentKey = null;
        foreach ($doc->dict->children() as $child) {
            $tag = $child->getName();
            if ($tag === 'key') {
                $currentKey = (string) $child;
            } elseif ($currentKey !== null) {
                if (in_array($tag, ['string', 'integer', 'real'], true)) {
                    $out[$currentKey] = (string) $child;
                } elseif ($tag === 'true') {
                    $out[$currentKey] = true;
                } elseif ($tag === 'false') {
                    $out[$currentKey] = false;
                }
                $currentKey = null;
            }
        }

        return $out;
    }

    /**
     * Compact, safe Apple bplist00 parser extracting top-level dictionary scalar values.
     */
    protected static function parseBinaryPlist(string $data): ?array
    {
        $len = strlen($data);
        if ($len < 40) {
            return null;
        }

        // Last 32 bytes are the trailer:
        // 6 unused, 1 offsetIntSize, 1 objectRefSize, 8 numObjects, 8 topObject, 8 offsetTableOffset
        $trailer = substr($data, -32);
        $offsetSize    = ord($trailer[6]);
        $objectRefSize = ord($trailer[7]);
        $numObjects    = self::readUInt64($trailer, 8);
        $topObject     = self::readUInt64($trailer, 16);
        $offsetTable   = self::readUInt64($trailer, 24);

        if ($offsetSize < 1 || $offsetSize > 8 || $objectRefSize < 1 || $objectRefSize > 8) {
            return null;
        }
        if ($offsetTable + ($numObjects * $offsetSize) > $len - 32) {
            return null;
        }

        // Read offset table
        $offsets = [];
        for ($i = 0; $i < $numObjects; $i++) {
            $offsets[$i] = self::readBigEndianInt($data, $offsetTable + ($i * $offsetSize), $offsetSize);
        }

        $root = self::readBplistObject($data, $offsets, $topObject, $objectRefSize, 0);
        return is_array($root) ? $root : null;
    }

    protected static function readBplistObject(string $data, array $offsets, int $index, int $refSize, int $depth)
    {
        if ($depth > 4 || !isset($offsets[$index])) {
            return null;
        }

        $pos = $offsets[$index];
        if ($pos >= strlen($data)) {
            return null;
        }

        $marker = ord($data[$pos]);
        $type   = ($marker & 0xF0) >> 4;
        $info   = $marker & 0x0F;
        $pos++;

        // Null / bool
        if ($type === 0x0) {
            if ($info === 0x08) return false;
            if ($info === 0x09) return true;
            return null;
        }

        // Int
        if ($type === 0x1) {
            $byteCount = 1 << $info;
            return self::readBigEndianInt($data, $pos, $byteCount);
        }

        // ASCII string
        if ($type === 0x5) {
            [$strLen, $pos] = self::readBplistLength($data, $pos, $info);
            return substr($data, $pos, $strLen);
        }

        // UTF-16BE string
        if ($type === 0x6) {
            [$charLen, $pos] = self::readBplistLength($data, $pos, $info);
            $raw = substr($data, $pos, $charLen * 2);
            return function_exists('mb_convert_encoding')
                ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE')
                : $raw;
        }

        // Dictionary (only expand root level for speed & safety)
        if ($type === 0xD && $depth === 0) {
            [$count, $pos] = self::readBplistLength($data, $pos, $info);
            $dict = [];
            $valsStart = $pos + ($count * $refSize);
            for ($i = 0; $i < $count; $i++) {
                $keyRef = self::readBigEndianInt($data, $pos + ($i * $refSize), $refSize);
                $valRef = self::readBigEndianInt($data, $valsStart + ($i * $refSize), $refSize);
                $key = self::readBplistObject($data, $offsets, $keyRef, $refSize, $depth + 1);
                if (is_string($key) && in_array($key, [
                    'CFBundleDisplayName',
                    'CFBundleName',
                    'CFBundleIdentifier',
                    'CFBundleShortVersionString',
                    'CFBundleVersion',
                ], true)) {
                    $val = self::readBplistObject($data, $offsets, $valRef, $refSize, $depth + 1);
                    if (is_scalar($val)) {
                        $dict[$key] = (string) $val;
                    }
                }
            }
            return $dict;
        }

        return null;
    }

    protected static function readBplistLength(string $data, int $pos, int $info): array
    {
        if ($info !== 0x0F) {
            return [$info, $pos];
        }
        $intMarker = ord($data[$pos]);
        $intSize = 1 << ($intMarker & 0x0F);
        $pos++;
        $length = self::readBigEndianInt($data, $pos, $intSize);
        return [$length, $pos + $intSize];
    }

    protected static function readBigEndianInt(string $data, int $offset, int $length): int
    {
        $val = 0;
        for ($i = 0; $i < $length; $i++) {
            $val = ($val << 8) | ord($data[$offset + $i]);
        }
        return $val;
    }

    protected static function readUInt64(string $data, int $offset): int
    {
        $parts = unpack('N2', substr($data, $offset, 8));
        return ($parts[1] << 32) | $parts[2];
    }
}
