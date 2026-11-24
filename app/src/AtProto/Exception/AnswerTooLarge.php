<?php

declare(strict_types=1);

namespace App\AtProto\Exception;

use Symfony\Component\HttpClient\Exception\TransportException;

/**
 * The answer is larger than the client reads. HttpClient gives it as the previous exception of a TransportException.
 */
final class AnswerTooLarge extends TransportException {}
