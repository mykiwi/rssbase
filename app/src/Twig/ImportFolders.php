<?php

declare(strict_types=1);

namespace App\Twig;

use App\Repository\OpmlImportFolderRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

final readonly class ImportFolders
{
    public function __construct(
        private OpmlImportFolderRepository $folders,
        private Security $security,
    ) {}

    /**
     * Whether the folders of the last import of the signed-in account wait for its choice.
     */
    #[AsTwigFunction('import_folders_pending')]
    public function pending(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser && [] !== $this->folders->proposalOf($user->did);
    }
}
