<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdminVoter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Zenstruck\Messenger\Monitor\Controller\MessengerMonitorController as MonitorController;

/**
 * The dashboard of the workers of Messenger: the queue, the failed messages, the history of the handled ones. Its
 * pages load Bootstrap and htmx from jsDelivr. /admin/messenger shows it in a frame, under the menu of the tools
 * (AdminController).
 */
#[Route('/admin/messenger/monitor')]
#[IsGranted(AdminVoter::ADMIN)]
final class MessengerMonitorController extends MonitorController {}
