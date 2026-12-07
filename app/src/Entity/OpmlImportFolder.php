<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OpmlImportFolderRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A folder of the file of an import that lists a feed: once the import ends, its page proposes the folders as
 * categories. The rows go once the account chose, or with the import that a new file replaces.
 */
#[ORM\Entity(repositoryClass: OpmlImportFolderRepository::class)]
#[ORM\Index(name: 'idx_opml_import_folder_import', columns: ['opml_import_id', 'folder'])]
class OpmlImportFolder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'opml_import_folder_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'opml_import_id', referencedColumnName: 'opml_import_id', nullable: false)]
    private OpmlImport $import;

    #[ORM\Column(length: 512)]
    private string $folder;

    /**
     * The key of the address of the feed in the file.
     */
    #[ORM\Column(length: 52)]
    private string $feedKey;

    public function __construct(OpmlImport $import, string $folder, string $feedKey)
    {
        $this->import = $import;
        $this->folder = $folder;
        $this->feedKey = $feedKey;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getImport(): OpmlImport
    {
        return $this->import;
    }

    public function getFolder(): string
    {
        return $this->folder;
    }

    public function getFeedKey(): string
    {
        return $this->feedKey;
    }
}
