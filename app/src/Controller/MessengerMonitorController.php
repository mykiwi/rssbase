<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdminVoter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Zenstruck\Messenger\Monitor\Controller\MessengerMonitorController as MonitorController;

/**
 * The dashboard of the workers of Messenger: the queue, the failed messages, the history of the handled ones. Its
 * pages load Bootstrap and htmx from jsDelivr.
 */
#[Route('/admin/messenger')]
#[IsGranted(AdminVoter::ADMIN)]
final class MessengerMonitorController extends MonitorController {}
