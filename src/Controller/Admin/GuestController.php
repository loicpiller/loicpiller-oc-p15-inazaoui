<?php

namespace App\Controller\Admin;

use App\Entity\Media;
use App\Entity\User;
use App\Form\GuestType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/guest')]
class GuestController extends AbstractController
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private Filesystem $filesystem,
        private string $projectDir,
    ) {
    }

    #[Route('', name: 'admin_guest_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/guest/index.html.twig', [
            'guests' => $this->userRepository->findGuestsWithMediaCount(),
        ]);
    }

    #[Route('/add', name: 'admin_guest_add', methods: ['GET', 'POST'])]
    public function add(Request $request, UserPasswordHasherInterface $passwordHasher): Response
    {
        $guest = new User();
        $form = $this->createForm(GuestType::class, $guest);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $guest->setPassword($passwordHasher->hashPassword($guest, $form->get('plainPassword')->getData()));
            $this->entityManager->persist($guest);
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('L\'invité %s a été ajouté.', $guest->getName()));

            return $this->redirectToRoute('admin_guest_index');
        }

        return $this->render('admin/guest/add.html.twig', ['form' => $form]);
    }

    /**
     * Blocks or unblocks the guests whose IDs are posted in "ids": one guest from the
     * buttons of a row, or the guests selected with the checkboxes.
     */
    #[Route('/access', name: 'admin_guest_access', methods: ['POST'])]
    #[IsCsrfTokenValid('guest-access')]
    public function access(Request $request): Response
    {
        $blocked = match ($request->request->getString('access')) {
            'revoke' => true,
            'restore' => false,
            default => throw $this->createNotFoundException('Unknown access action.'),
        };

        $ids = array_map('intval', $request->request->all('ids'));
        $guests = $ids ? $this->userRepository->findGuestsByIds($ids) : [];

        if (!$guests) {
            $this->addFlash('warning', 'Aucun invité sélectionné.');

            return $this->redirectToRoute('admin_guest_index');
        }

        foreach ($guests as $guest) {
            $guest->setBlocked($blocked);
        }
        $this->entityManager->flush();

        $names = implode(', ', array_map(static fn (User $guest): string => $guest->getName(), $guests));
        $this->addFlash('success', $blocked ? "Accès révoqué : $names." : "Accès rétabli : $names.");

        return $this->redirectToRoute('admin_guest_index');
    }

    /**
     * Deletes the guest, their media (ORM cascade, and ON DELETE CASCADE in the database)
     * and the files of their media. The ID of Ina gives a 404.
     */
    #[Route('/{id}/delete', name: 'admin_guest_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"guest-delete-" ~ args["guest"].getId()'))]
    public function delete(#[MapEntity(expr: 'repository.findOneBy({"id": id, "admin": false})')] User $guest): Response
    {
        $files = $guest->getMedias()->map(
            fn (Media $media): string => "$this->projectDir/public/{$media->getPath()}"
        )->toArray();
        $name = $guest->getName();

        $this->entityManager->remove($guest);
        $this->entityManager->flush();
        // Removed after the flush: a failed flush keeps the files of the media still in the database.
        $this->filesystem->remove($files);

        $this->addFlash('success', sprintf('L\'invité %s et ses %d média(s) ont été supprimés.', $name, count($files)));

        return $this->redirectToRoute('admin_guest_index');
    }
}
