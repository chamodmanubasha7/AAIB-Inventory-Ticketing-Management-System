<?php

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Stores uploads under writable/uploads, outside the web root, with random names.
 * They are only served through FileController, which checks permissions.
 */
class UploadService extends BaseService
{
    public function path(string $area, string $storedName): string
    {
        return WRITEPATH . 'uploads/' . $area . '/' . basename($storedName);
    }

    /**
     * Validates and stores one file.
     *
     * @return array{kind:string,original_name:string,stored_name:string,mime_type:string,size_bytes:int}
     */
    public function store(UploadedFile $file, string $area, bool $allowDocuments = true): array
    {
        $cfg  = config('Aaib');
        $name = mb_substr(basename(str_replace('\\', '/', $file->getClientName())), -200);
        if (! $file->isValid()) {
            log_message('warning', 'Upload to {area} failed for user {user}: error {code}', ['area' => $area, 'user' => $this->userId(), 'code' => $file->getError()]);
            $tooLarge = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            $this->fail($tooLarge ? "“{$name}” is larger than " . ($cfg->maxDocumentBytes / 1048576) . ' MB.' : "“{$name}” could not be uploaded. Please try again.");
        }
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $kind = isset($cfg->imageTypes[$ext]) ? 'image' : 'document';
        $mime = $file->getMimeType(); // detected from the content, not sent by the browser
        $ok   = $cfg->imageTypes[$ext] ?? ($allowDocuments ? ($cfg->documentTypes[$ext] ?? []) : []);
        if (! in_array($mime, $ok, true)) {
            $list = array_keys($allowDocuments ? $cfg->imageTypes + $cfg->documentTypes : $cfg->imageTypes);
            $this->fail("“{$name}” is not an accepted file type. Allowed: " . implode(', ', $list) . '.');
        }
        $max = $kind === 'image' ? $cfg->maxImageBytes : $cfg->maxDocumentBytes;
        if ($file->getSize() > $max) {
            $this->fail("“{$name}” is larger than " . ($max / 1048576) . ' MB.');
        }

        $stored = bin2hex(random_bytes(20)) . '.' . $ext;
        $dir    = WRITEPATH . 'uploads/' . $area;
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file->move($dir, $stored);
        if ($kind === 'image') {
            $this->optimise($dir . '/' . $stored, $name);
        }

        return [
            'kind' => $kind, 'original_name' => $name, 'stored_name' => $stored,
            'mime_type' => $mime, 'size_bytes' => (int) filesize($dir . '/' . $stored),
        ];
    }

    /**
     * Stores the chosen files of a form field and links them to their owner.
     *
     * @param array<UploadedFile>|null $files
     * @param array<string,mixed>      $link  e.g. ['asset_id' => 5]
     */
    public function attach(?array $files, string $area, string $table, array $link): int
    {
        $count = 0;
        foreach ($files ?? [] as $file) {
            if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $this->insert($table, $this->store($file, $area) + $link + ['uploaded_by' => $this->userId() ?: null, 'created_at' => $this->now()]);
            $count++;
        }

        return $count;
    }

    public function remove(string $area, ?string $storedName): void
    {
        if ($storedName && is_file($this->path($area, $storedName))) {
            unlink($this->path($area, $storedName));
        }
    }

    /** Re-encodes the picture: limits its size and drops metadata or anything hidden in it. */
    private function optimise(string $path, string $name): void
    {
        $edge = config('Aaib')->maxImageEdge;
        $size = @getimagesize($path);
        if (! $size || $size[0] * $size[1] > 50_000_000) {
            @unlink($path);
            $this->fail("“{$name}” is not a readable picture or its dimensions are too large.");
        }
        try {
            $image = service('image', 'gd', null, false)->withFile($path)->reorient(true);
            if (max($size[0], $size[1]) > $edge) {
                $image->resize($edge, $edge, true, $size[0] >= $size[1] ? 'width' : 'height');
            } else {
                $image->resize($size[0], $size[1]);
            }
            $image->save($path, 85);
        } catch (\Throwable $e) {
            log_message('warning', 'Picture could not be processed: ' . $e->getMessage());
            @unlink($path);
            $this->fail("“{$name}” could not be processed as a picture.");
        }
    }
}
