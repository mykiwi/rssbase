<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Articles", where the login leads: the articles of the feeds that the account follows.
 */
final class FeedsController extends AbstractController
{
    #[Route('/feeds', name: 'feeds', methods: ['GET'])]
    public function show(): Response
    {
        return $this->render('feeds/index.html.twig');
    }
}
