<?php
declare(strict_types=1);

namespace App\Service;

use Psr\Http\Message\UploadedFileInterface;

final class GameImage
{
    public static function save(?UploadedFileInterface $file): ?string
    {
        if (!$file || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file->getError() !== UPLOAD_ERR_OK || $file->getSize() > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('admin_image_invalid');
        }
        $stream = $file->getStream();
        $stream->rewind();
        $bytes = $stream->read(5 * 1024 * 1024 + 1);
        // Use the image contents to pick the extension, since the uploaded filename can be wrong.
        $info = @getimagesizefromstring($bytes);
        $extension = $info
            ? [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][
                    $info[2]
                ] ?? null
            : null;
        if (strlen($bytes) > 5 * 1024 * 1024 || !$extension || $info[0] > 6000 || $info[1] > 6000) {
            throw new \InvalidArgumentException('admin_image_invalid');
        }
        $folder = __DIR__ . '/../../public/assets/uploads/games';
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new \InvalidArgumentException('admin_image_invalid');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if (file_put_contents($folder . '/' . $name, $bytes, LOCK_EX) === false) {
            throw new \InvalidArgumentException('admin_image_invalid');
        }
        return '/assets/uploads/games/' . $name;
    }
}
