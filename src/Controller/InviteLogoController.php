<?php

namespace App\Controller;

use App\Services\InviteLogo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Serves the uploaded logo to the mail clients of whoever was invited, so without a login.
 */
class InviteLogoController extends AbstractController
{
    #[Route('/branding/logo', name: 'invite_logo', methods: ['GET'])]
    public function logo(InviteLogo $logo): Response
    {
        $path = $logo->path();
        if (!$path) {
            throw $this->createNotFoundException();
        }

        // The address in the emails carries the version, so a new logo has a new address. An
        // older one gets the current logo: better in an old email than a broken image.
        return (new BinaryFileResponse($path, 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
        ]))->setPublic()->setMaxAge(604800);
    }
}
