<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The content of the file that the user sent.
 */
final class UploadedOpml
{
    /**
     * The default upload_max_filesize of PHP, which the server keeps: about 10,000 feeds.
     */
    private const int MAX_BYTES = 2 * 1024 * 1024;

    /**
     * @return ?string null when the file is larger than the server accepts, and an empty content when no file came:
     *                 it is no OPML document
     */
    public static function contentOf(mixed $file): ?string
    {
        if (!$file instanceof UploadedFile) {
            return '';
        }

        if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], strict: true)) {
            return null;
        }

        if (!$file->isValid()) {
            return '';
        }

        $content = $file->getContent();

        return \strlen($content) > self::MAX_BYTES ? null : $content;
    }
}
