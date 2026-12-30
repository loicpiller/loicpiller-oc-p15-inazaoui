<?php

namespace App\Controller\Admin;

use App\Entity\Media;
use App\Entity\User;
use App\Form\MediaType;
use App\Repository\MediaRepository;
use App\Security\Voter\MediaVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class MediaController extends AbstractController
{
    private const MEDIAS_PER_PAGE = 25;

    public function __construct(
        private MediaRepository $mediaRepository,
        private EntityManagerInterface $entityManager,
        private string $projectDir,
    ) {
    }

    #[Route('/admin/media', name: 'admin_media_index')]
    public function index(Request $request): Response
    {
        $criteria = [];

        if (!$this->isGranted('ROLE_ADMIN')) {
            $criteria['user'] = $this->getUser();
        }

        $totalPages = max(1, (int) ceil($this->mediaRepository->count($criteria) / self::MEDIAS_PER_PAGE));
        $page = min(max(1, $request->query->getInt('page', 1)), $totalPages);

        $medias = $this->mediaRepository->findBy(
            $criteria,
            ['id' => 'ASC'],
            self::MEDIAS_PER_PAGE,
            self::MEDIAS_PER_PAGE * ($page - 1)
        );

        return $this->render('admin/media/index.html.twig', [
            'medias' => $medias,
            'totalPages' => $totalPages,
            'page' => $page,
        ]);
    }

    #[Route('/admin/media/add', name: 'admin_media_add')]
    public function add(Request $request, #[CurrentUser] User $user): Response
    {
        $media = new Media();
        $form = $this->createForm(MediaType::class, $media, ['is_admin' => $this->isGranted('ROLE_ADMIN')]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->isGranted('ROLE_ADMIN')) {
                $media->setUser($user);
            }
            $fileName = md5(uniqid()).'.'.$media->getFile()->guessExtension();
            $media->setPath('uploads/'.$fileName);
            $media->getFile()->move($this->projectDir.'/public/uploads', $fileName);
            $this->entityManager->persist($media);
            $this->entityManager->flush();

            return $this->redirectToRoute('admin_media_index');
        }

        return $this->render('admin/media/add.html.twig', ['form' => $form]);
    }

    #[Route('/admin/media/delete/{id}', name: 'admin_media_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('media-delete')]
    #[IsGranted(MediaVoter::MANAGE, subject: 'media')]
    public function delete(Media $media): Response
    {
        $this->entityManager->remove($media);
        $this->entityManager->flush();
        unlink($this->projectDir.'/public/'.$media->getPath());

        return $this->redirectToRoute('admin_media_index');
    }
}
