<?php

declare(strict_types=1);

namespace App\AtProto\Space\Exception;

/**
 * The PDS refuses the access token, or the token does not grant the space.
 */
final class SpaceRefused extends \RuntimeException {}
