<?php

namespace Doppar\Ripple\FileUpload;

use Doppar\Ripple\Support\Config;

final class FileUploadService
{
    /**
     * Extensions accepted when ripple.file_upload.allowed_extensions is not configured.
     *
     * @var list<string>
     */
    private const DEFAULT_ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx',
        'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'zip', 'mp3', 'wav', 'ogg', 'mp4', 'mov', 'webm',
    ];

    /**
     * Extensions a web server may execute or treat as configuration; never stored, even when allowed.
     *
     * @var list<string>
     */
    private const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'pgif',
        'shtml', 'htaccess', 'htpasswd', 'ini', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh',
    ];

    /**
     * Store an uploaded file under the temporary path and return its identifier.
     *
     * @param mixed $file
     * @param string $componentId
     * @return string
     */
    public function storeTemporary(mixed $file, string $componentId): string
    {
        if (! $this->isSafeComponentId($componentId)) {
            throw new \InvalidArgumentException('Invalid upload component id.');
        }

        $disk = $this->diskName();
        $base = trim((string) Config::get('ripple.file_upload.temporary_path', 'ripple/temp'), '/');
        $id = bin2hex(random_bytes(16));
        $rawOriginal = method_exists($file, 'getClientOriginalName')
            ? (string) $file->getClientOriginalName()
            : 'upload.bin';
        $original = $this->safeBasename($rawOriginal) ?? 'upload.bin';
        if (! $this->isAllowedFilename($original)) {
            throw new \InvalidArgumentException('Upload file type is not allowed.');
        }
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $filename = $id . (preg_match('/^[a-z0-9]{1,16}$/', $ext) === 1 ? '.' . $ext : '');
        $relative = $base . '/' . $componentId . '/' . $filename;

        if (method_exists($file, 'storeAs')) {
            $file->storeAs($base . '/' . $componentId, $filename, $disk);
        } elseif (is_object($file) && method_exists($file, 'getRealPath')) {
            $contents = file_get_contents($file->getRealPath());
            if ($contents !== false) {
                $full = $this->absolutePath($relative, $disk);
                $dir = dirname($full);
                if (! is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                file_put_contents($full, $contents);
            }
        }

        $this->writeMeta($id, [
            'path' => $relative,
            'disk' => $disk,
            'original' => $original,
            'component' => $componentId,
            'created' => time(),
        ]);

        return $id;
    }

    /**
     * Determine whether a component id is safe to use as a storage folder name.
     *
     * @param string $componentId
     * @return bool
     */
    public function isSafeComponentId(string $componentId): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $componentId) === 1;
    }

    /**
     * Determine whether a client filename has an extension that may be stored.
     *
     * @param string $filename
     * @return bool
     */
    public function isAllowedFilename(string $filename): bool
    {
        $name = strtolower(basename(str_replace('\\', '/', $filename)));
        $ext = pathinfo($name, PATHINFO_EXTENSION);

        if (! in_array($ext, $this->allowedExtensions(), true) || in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
            return false;
        }

        // Catch double extensions such as "shell.php.jpg" that some servers still execute.
        foreach (array_slice(explode('.', $name), 1, -1) as $inner) {
            if (in_array($inner, self::BLOCKED_EXTENSIONS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the disk-relative path of a temporary upload.
     *
     * @param string $identifier
     * @return string|null
     */
    public function getTemporaryPath(string $identifier): ?string
    {
        $meta = $this->readMeta($identifier);

        return is_array($meta) ? ($meta['path'] ?? null) : null;
    }

    /**
     * Get the absolute filesystem path of a temporary upload if the file exists.
     *
     * @param string $identifier
     * @return string|null
     */
    public function getTemporaryAbsolutePath(string $identifier): ?string
    {
        $meta = $this->readMeta($identifier);
        if (! is_array($meta) || empty($meta['path'])) {
            return null;
        }

        $full = $this->absolutePath((string) $meta['path'], isset($meta['disk']) ? (string) $meta['disk'] : null);

        return is_file($full) ? $full : null;
    }

    /**
     * Get the original client filename of a temporary upload.
     *
     * @param string $identifier
     * @return string|null
     */
    public function getTemporaryFileOriginalName(string $identifier): ?string
    {
        $meta = $this->readMeta($identifier);

        return is_array($meta) ? ($meta['original'] ?? null) : null;
    }

    /**
     * Move a temporary upload to a permanent destination and return the stored relative path.
     *
     * @param string $identifier
     * @param string $destinationPath
     * @param string|null $disk
     * @param bool $useOriginalName
     * @return string|null
     */
    public function moveToPermanent(string $identifier, string $destinationPath, ?string $disk = null, bool $useOriginalName = false): ?string
    {
        $meta = $this->readMeta($identifier);
        if (! is_array($meta) || empty($meta['path'])) {
            return null;
        }

        $sourceDisk = isset($meta['disk']) ? (string) $meta['disk'] : $this->diskName();
        $destDisk = $disk ?? $sourceDisk;
        $source = $this->absolutePath((string) $meta['path'], $sourceDisk);
        if (! is_file($source)) {
            return null;
        }

        if ($useOriginalName && ! empty($meta['original'])) {
            $safe = $this->safeBasename((string) $meta['original']);
            if ($safe === null) {
                throw new \InvalidArgumentException('Invalid upload filename.');
            }
            $destinationPath = rtrim(dirname($destinationPath), '/') . '/' . $this->portableFilename($safe);
        }

        $destinationPath = ltrim(str_replace('\\', '/', $destinationPath), '/');
        if (str_contains($destinationPath, '..')) {
            throw new \InvalidArgumentException('Invalid upload destination path.');
        }

        $dest = $this->absolutePath($destinationPath, $destDisk);
        $dir = dirname($dest);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (! @rename($source, $dest)) {
            return null;
        }
        $this->deleteMeta($identifier);

        return $destinationPath;
    }

    /**
     * Delete a temporary upload and its metadata.
     *
     * @param string $identifier
     * @return bool
     */
    public function deleteTemporary(string $identifier): bool
    {
        $full = $this->getTemporaryAbsolutePath($identifier);
        if ($full !== null) {
            @unlink($full);
        }
        $this->deleteMeta($identifier);

        return true;
    }

    /**
     * Delete temporary uploads older than the configured cleanup window and return the count removed.
     *
     * @return int
     */
    public function cleanupOldFiles(): int
    {
        $hours = (int) Config::get('ripple.file_upload.cleanup_after_hours', 24);
        $cutoff = time() - ($hours * 3600);
        $metaDir = $this->metaDir();
        if (! is_dir($metaDir)) {
            return 0;
        }

        $deleted = 0;
        foreach (glob($metaDir . '/*.json') ?: [] as $file) {
            $meta = json_decode((string) file_get_contents($file), true);
            if (! is_array($meta) || ($meta['created'] ?? 0) > $cutoff) {
                continue;
            }
            $id = basename($file, '.json');
            $this->deleteTemporary($id);
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Get the configured upload extension allowlist, normalized to lowercase.
     *
     * @return list<string>
     */
    private function allowedExtensions(): array
    {
        $configured = Config::get('ripple.file_upload.allowed_extensions', self::DEFAULT_ALLOWED_EXTENSIONS);
        $list = is_string($configured) ? explode(',', $configured) : (array) $configured;

        $extensions = [];
        foreach ($list as $ext) {
            $ext = strtolower(ltrim(trim((string) $ext), '.'));
            if ($ext !== '') {
                $extensions[] = $ext;
            }
        }

        return $extensions;
    }

    /**
     * Get the configured upload disk name.
     *
     * @return string
     */
    private function diskName(): string
    {
        return (string) Config::get('ripple.file_upload.disk', 'local');
    }

    /**
     * Resolve filesystem root for a disk (filesystem.disks.{name}.root).
     *
     * @param string|null $disk
     * @return string
     */
    private function diskRoot(?string $disk = null): string
    {
        $disk ??= $this->diskName();

        if (function_exists('config')) {
            try {
                $root = config("filesystem.disks.{$disk}.root");
                if (is_string($root) && $root !== '') {
                    return rtrim($root, '/\\');
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        // Match Doppar's default local disk when config isn't booted (package tests).
        return function_exists('storage_path') ? storage_path('app') : sys_get_temp_dir();
    }

    /**
     * Resolve a disk-relative path to an absolute filesystem path.
     *
     * @param string $relative
     * @param string|null $disk
     * @return string
     */
    private function absolutePath(string $relative, ?string $disk = null): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');

        return $this->diskRoot($disk) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    /**
     * Write the metadata JSON file for a temporary upload.
     *
     * @param string $id
     * @param array<string, mixed> $meta
     * @return void
     */
    private function writeMeta(string $id, array $meta): void
    {
        $dir = $this->metaDir();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/' . $id . '.json', json_encode($meta, JSON_THROW_ON_ERROR));
    }

    /**
     * Read the metadata for a temporary upload, or null when missing or invalid.
     *
     * @param string $id
     * @return array<string, mixed>|null
     */
    private function readMeta(string $id): ?array
    {
        if (! $this->isSafeMetaId($id)) {
            return null;
        }

        $file = $this->metaDir() . '/' . $id . '.json';
        if (! is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /**
     * Delete the metadata file for a temporary upload.
     *
     * @param string $id
     * @return void
     */
    private function deleteMeta(string $id): void
    {
        if (! $this->isSafeMetaId($id)) {
            return;
        }

        $file = $this->metaDir() . '/' . $id . '.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * Get the absolute directory where upload metadata is stored.
     *
     * @return string
     */
    private function metaDir(): string
    {
        // Meta stays on the configured upload disk under ripple/meta
        return $this->absolutePath('ripple/meta');
    }

    /**
     * Determine whether an identifier is a safe hexadecimal metadata id.
     *
     * @param string $id
     * @return bool
     */
    private function isSafeMetaId(string $id): bool
    {
        return $id !== ''
            && ! str_contains($id, '..')
            && ! str_contains($id, '/')
            && ! str_contains($id, '\\')
            && ctype_xdigit($id);
    }

    /**
     * Get a safe basename from a client filename, or null if it looks like path traversal.
     *
     * @param string $name
     * @return string|null
     */
    private function safeBasename(string $name): ?string
    {
        $normalized = str_replace('\\', '/', $name);
        if (
            $normalized === ''
            || str_contains($normalized, '..')
            || str_starts_with($normalized, '/')
            || preg_match('#^[A-Za-z]:/#', $normalized) === 1
        ) {
            return null;
        }

        $base = basename($normalized);
        if ($base === '' || $base === '.' || $base === '..') {
            return null;
        }

        return $base;
    }

    /**
     * Replace the characters that Windows does not allow in a filename.
     *
     * @param string $name
     * @return string
     */
    private function portableFilename(string $name): string
    {
        return preg_replace('/[<>:"|?*\x00-\x1F]/', '-', $name) ?? $name;
    }
}
