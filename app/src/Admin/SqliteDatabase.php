<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * A SQLite database of RssBase on disk: its file, its size with the write-ahead log beside it, which holds the writes
 * not yet copied into the file, and the free pages in it, which a VACUUM gives back.
 */
final readonly class SqliteDatabase
{
    public function __construct(
        public string $file,
        public Bytes $size,
        public Bytes $free,
    ) {}
}
