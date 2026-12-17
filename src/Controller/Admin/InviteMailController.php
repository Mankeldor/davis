<?php

namespace App\Controller\Admin;

use App\Services\InviteLogo;
use App\Services\SchedulingMail;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * How the invitation emails look: a preview, and the logo.
 */
#[Route('/dashboard/invitation-emails', name: 'invite_mail')]
class InviteMailController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    public function index(SchedulingMail $mail, InviteLogo $logo, TranslatorInterface $trans): Response
    {
        $start = new \DateTimeImmutable('tomorrow 10:00');
        $organizer = $trans->trans('invite_mail.sample.organizer');

        $preview = $mail->render($mail->context('REQUEST', [
            'senderName' => $organizer,
            'recipientName' => null,
            'summary' => $trans->trans('invite_mail.sample.summary'),
            'start' => $start,
            'end' => $start->modify('+1 hour'),
            'allDay' => false,
            'recurring' => false,
            'attendees' => [
                ['cn' => $organizer, 'email' => 'organizer@example.org', 'role' => 'CHAIR'],
                ['cn' => 'guest@example.org', 'email' => 'guest@example.org', 'role' => null],
            ],
            'location' => false,
            'locationImageDataAsBase64' => false,
            'locationLink' => false,
            'url' => false,
            'description' => false,
            'attached' => true,
        ]));

        return $this->render('invite_mail/index.html.twig', [
            'preview' => $preview['html'],
            'uploaded' => null !== $logo->path(),
            'configuredLogo' => $mail->configuredLogoUrl(),
            'maxBytes' => InviteLogo::MAX_BYTES,
        ]);
    }

    #[Route('/logo', name: '_logo', methods: ['POST'])]
    public function upload(Request $request, InviteLogo $logo, TranslatorInterface $trans, LoggerInterface $logger): Response
    {
        $this->checkToken($request);

        $file = $request->files->get('logo');
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > InviteLogo::MAX_BYTES) {
            return $this->back('danger', $trans->trans('invite_mail.logo.unusable'));
        }

        try {
            $logo->store($file->getContent());
        } catch (\InvalidArgumentException) {
            return $this->back('danger', $trans->trans('invite_mail.logo.unusable'));
        } catch (\RuntimeException $e) {
            $logger->error('The logo for the invitation emails could not be stored', ['exception' => $e->getMessage()]);

            return $this->back('danger', $trans->trans('invite_mail.logo.not_written'));
        }

        return $this->back('success', $trans->trans('invite_mail.logo.saved'));
    }

    #[Route('/logo/delete', name: '_logo_delete', methods: ['POST'])]
    public function delete(Request $request, InviteLogo $logo, TranslatorInterface $trans, LoggerInterface $logger): Response
    {
        $this->checkToken($request);

        try {
            $logo->remove();
        } catch (\RuntimeException $e) {
            $logger->error('The logo for the invitation emails could not be deleted', ['exception' => $e->getMessage()]);

            return $this->back('danger', $trans->trans('invite_mail.logo.not_written'));
        }

        return $this->back('success', $trans->trans('invite_mail.logo.deleted'));
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('admin_action', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function back(string $label, string $message): Response
    {
        $this->addFlash($label, $message);

        return $this->redirectToRoute('invite_mail');
    }
}
