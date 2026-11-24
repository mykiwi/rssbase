<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Directory\AccountDirectory;
use App\AtProto\Directory\Suggestion;
use App\AtProto\Identity\Handle;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The accounts suggested under the login field, within the limit of each visitor: past it, the field
 * works as it did before suggestions, and nothing says why.
 */
final readonly class LoginSuggestions
{
    public function __construct(
        private AccountDirectory $directory,
        #[Target('login_suggestions')]
        private RateLimiterFactoryInterface $limiter,
        private RequestStack $requests,
    ) {}

    /**
     * @return ?list<Suggestion> null when the directory cannot be asked or did not answer
     */
    public function for(string $input): ?array
    {
        if (\strlen(Handle::normalizeInput($input)) < AccountDirectory::MIN_TERM_LENGTH) {
            return [];
        }

        $address = $this->requests->getMainRequest()?->getClientIp() ?? '';

        if (!$this->limiter->create($address)->consume()->isAccepted()) {
            return null;
        }

        return $this->directory->search($input);
    }
}
