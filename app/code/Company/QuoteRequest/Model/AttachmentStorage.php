<?php
/**
 * Stores quote request attachments outside the public web root.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\App\Filesystem\DirectoryList;
use Psr\Log\LoggerInterface;

class AttachmentStorage
{
    private const SUBDIR = 'company/quote_request';

    private const MIME_BY_EXT = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
    ];

    /**
     * @param Config $config
     * @param Filesystem $filesystem
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly Filesystem $filesystem,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Validate and persist uploaded files.
     *
     * @param array<int, array<string, mixed>> $files raw $_FILES style entries
     * @param int $requestId
     * @param int|null $storeId
     * @return array<int, array<string, mixed>> rows to insert
     * @throws LocalizedException
     */
    public function saveAll(array $files, int $requestId, ?int $storeId = null): array
    {
        $rows = [];
        $maxFiles = $this->config->getMaxAttachments($storeId);
        $count = 0;

        foreach ($files as $file) {
            if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($count >= $maxFiles) {
                throw new LocalizedException(__('You can upload at most %1 files.', $maxFiles));
            }
            $rows[] = $this->storeOne($file, $requestId, $storeId);
            $count++;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $file
     * @param int $requestId
     * @param int|null $storeId
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function storeOne(array $file, int $requestId, ?int $storeId): array
    {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new LocalizedException(__('One of the uploaded files could not be received.'));
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new LocalizedException(__('One of the uploaded files is invalid.'));
        }

        $size = (int)($file['size'] ?? 0);
        $maxBytes = $this->config->getMaxAttachmentSizeMb($storeId) * 1024 * 1024;
        if ($size <= 0 || $size > $maxBytes) {
            throw new LocalizedException(
                __('Each file must be smaller than %1 MB.', $this->config->getMaxAttachmentSizeMb($storeId))
            );
        }

        $originalName = (string)($file['name'] ?? 'file');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = $this->config->getAllowedExtensions($storeId);
        if ($extension === '' || !in_array($extension, $allowed, true)) {
            throw new LocalizedException(
                __('File type "%1" is not allowed. Allowed: %2.', $extension, implode(', ', $allowed))
            );
        }

        $mime = (string)(mime_content_type($tmpPath) ?: '');
        $allowedMimes = self::MIME_BY_EXT[$extension] ?? [];
        if (!in_array($mime, $allowedMimes, true)) {
            throw new LocalizedException(__('The real content of "%1" does not match its extension.', $originalName));
        }

        if ($extension !== 'pdf' && @getimagesize($tmpPath) === false) {
            throw new LocalizedException(__('The file "%1" is not a valid image.', $originalName));
        }

        if ($extension === 'pdf') {
            $handle = fopen($tmpPath, 'rb');
            $head = $handle !== false ? (string)fread($handle, 4) : '';
            if ($handle !== false) {
                fclose($handle);
            }
            if ($head !== '%PDF') {
                throw new LocalizedException(__('The file "%1" is not a valid PDF.', $originalName));
            }
        }

        $newName = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeDir = self::SUBDIR . '/' . $requestId;
        $relativePath = $relativeDir . '/' . $newName;

        $varDir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $varDir->create($relativeDir);
        $content = (string)file_get_contents($tmpPath);
        $varDir->writeFile($relativePath, $content);

        return [
            'original_name' => $this->sanitizeName($originalName),
            'stored_path' => $relativePath,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'sha256' => hash('sha256', $content),
        ];
    }

    /**
     * @param string $storedPath
     * @return string
     * @throws LocalizedException
     */
    public function read(string $storedPath): string
    {
        if (!str_starts_with($storedPath, self::SUBDIR . '/')) {
            throw new LocalizedException(__('Invalid attachment path.'));
        }

        $varDir = $this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR);
        if (!$varDir->isFile($storedPath)) {
            throw new LocalizedException(__('Attachment not found.'));
        }

        return (string)$varDir->readFile($storedPath);
    }

    /**
     * @param string $storedPath
     * @return void
     */
    public function delete(string $storedPath): void
    {
        if (!str_starts_with($storedPath, self::SUBDIR . '/')) {
            return;
        }

        try {
            $varDir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
            if ($varDir->isFile($storedPath)) {
                $varDir->delete($storedPath);
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('Quote request attachment cleanup failed: ' . $exception->getMessage());
        }
    }

    /**
     * @param string $name
     * @return string
     */
    private function sanitizeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'file';

        return mb_substr($name, 0, 255);
    }
}
