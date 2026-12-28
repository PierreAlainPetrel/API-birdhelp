<?php

namespace App\Controller;

use App\Entity\Fiche;
use App\Repository\FicheRepository;
use App\Repository\UserRepository;
use App\Services\FicheToJsonFormat;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * ATTENTION : l'utilisateur est identifié par l'email qu'il déclare, sans
 * preuve. Ne pas mettre en ligne avant d'avoir une vraie authentification.
 */
class UserController extends AbstractController
{
    protected $helperRepository;
    protected $ficheRepository;
    protected $ficheToJsonFormat;

    public function __construct(UserRepository $userRepository, FicheRepository $ficheRepository, FicheToJsonFormat $ficheToJsonFormat)
    {
        $this->helperRepository = $userRepository;
        $this->ficheRepository = $ficheRepository;
        $this->ficheToJsonFormat = $ficheToJsonFormat;
    }

    /**
     * @Route("/user/fiches/{email}", name="get_all_fiches_by_user", methods="GET")
     */
    public function getAllfichesByUser(string $email)
    {
        $user = $this->helperRepository->findOneBy(["Email" => $email]);
        $fiches = $user ? $this->ficheRepository->findBy(["helper" => $user], ["date" => "DESC"]) : [];

        return new JsonResponse(array_map([$this->ficheToJsonFormat, "format"], $fiches));
    }

    /**
     * @Route("/user/delete/fiche/{id}", name="delete_fiche_by_id", requirements={"id"="\d+"}, methods="POST")
     */
    public function deleteFicheuserById(int $id, Request $request, EntityManagerInterface $em)
    {
        $params = json_decode($request->getContent(), true);
        $fiche = $this->ficheRepository->find($id);
        if ($error = $this->refuse($fiche, $params["email"] ?? null)) {
            return $error;
        }

        // La fiche et la coordonnée se référencent mutuellement : il faut
        // rompre un des deux liens avant de supprimer.
        $coordinate = $fiche->getCoordinate();
        if ($coordinate) {
            $coordinate->setFiche(null);
            $fiche->setCoordinate(null);
            $em->flush();
            $em->remove($coordinate);
        }
        $em->remove($fiche);
        $em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @Route("/user/fiche/update/{id}", name="fiche_update_by_id", requirements={"id"="\d+"}, methods="POST")
     */
    public function updateFicheById(int $id, Request $request, EntityManagerInterface $em)
    {
        $params = json_decode($request->getContent(), true) ?? [];
        // La fiche modifiée est celle de l'URL, jamais celle du corps.
        $fiche = $this->ficheRepository->find($id);
        if ($error = $this->refuse($fiche, $params["helper"]["Email"] ?? null)) {
            return $error;
        }

        try {
            $this->ficheToJsonFormat->updateFiche($fiche, $params);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(["message" => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
        $em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @Route("/user/fiche/count/{email}", name="get_count_signalement", methods="GET")
     */
    public function getCountFicheByUserId(string $email)
    {
        $user = $this->helperRepository->findOneBy(["Email" => $email]);

        return new JsonResponse($user ? $this->ficheRepository->count(["helper" => $user]) : 0);
    }

    private function refuse(?Fiche $fiche, ?string $email): ?JsonResponse
    {
        if (!$fiche) {
            return new JsonResponse(["message" => "Fiche introuvable"], Response::HTTP_NOT_FOUND);
        }
        $helper = $fiche->getHelper();
        if (!$helper || $email === null || $helper->getEmail() !== $email) {
            return new JsonResponse(["message" => "Cette fiche ne vous appartient pas"], Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
