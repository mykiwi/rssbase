<?php

declare(strict_types=1);

namespace App\AtProto\Repo\Exception;

/**
 * The PDS refused the access token for this write: the provider did not grant it, the account withdrew it, or the
 * token expired.
 */
final class WriteRefused extends \RuntimeException {}
