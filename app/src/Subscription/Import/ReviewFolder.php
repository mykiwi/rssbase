<?php

declare(strict_types=1);

namespace App\Subscription\Import;

/**
 * The lines of the review that a folder of the file holds, which the user may set at once.
 */
final readonly class ReviewFolder
{
    /**
     * @param ?string                   $name  null for the feeds outside a folder
     * @param non-empty-list<ReviewLine> $lines
     */
    public function __construct(
        public ?string $name,
        public array $lines,
    ) {}

    /**
     * The folders in the order where the file first names them.
     *
     * @param list<ReviewLine> $lines in the order of the file
     *
     * @return list<self>
     */
    public static function of(array $lines): array
    {
        // A name made of digits would become an integer key: each key starts with a character no title holds.
        $byFolder = [];
        foreach ($lines as $line) {
            $byFolder["\0" . ($line->folder ?? '')][] = $line;
        }

        $folders = [];
        foreach ($byFolder as $folderLines) {
            $folders[] = new self($folderLines[0]->folder, $folderLines);
        }

        return $folders;
    }
}
