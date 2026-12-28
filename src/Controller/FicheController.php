<?php

namespace App\Controller;

use App\Repository\FicheRepository;
use App\Repository\GeographicCoordinateRepository;
use App\Services\FicheToJsonFormat;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;


class FicheController extends AbstractController
{
    protected $ficheRepository;
    protected $em;
    protected $geographicCoordinateRepository;
    protected $ficheToJsonFormat;

    public function __construct(
        FicheRepository $ficheRepository,
        EntityManagerInterface $em,
        GeographicCoordinateRepository $geographicCoordinateRepository,
        FicheToJsonFormat $ficheToJsonFormat
    ) {
        $this->ficheRepository = $ficheRepository;
        $this->em = $em;
        $this->geographicCoordinateRepository = $geographicCoordinateRepository;
        $this->ficheToJsonFormat = $ficheToJsonFormat;
    }

    /**
     * @Route("/fiche", name="post_new_fiche", methods="POST")
     */
    public function postFiche(Request $request)
    {
        try {
            $this->ficheToJsonFormat->jsonToFiche(json_decode($request->getContent(), true) ?? [], $this->em);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(["message" => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(["message" => "Fiche ajoutée"], Response::HTTP_CREATED);
    }

    /**
     * @Route("/fiche/{id}", name="get_fiche_by_id", requirements={"id"="\d+"}, methods="GET")
     */
    public function getFicheById(int $id)
    {
        $fiche = $this->ficheRepository->find($id);
        if (!$fiche) {
            return new JsonResponse(["message" => "Fiche introuvable"], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->ficheToJsonFormat->format($fiche));
    }

    /**
     * @Route("/fiche/coordinate/{id}", name="get_fiche_by_coordinate_id", requirements={"id"="\d+"}, methods="GET")
     */
    public function getFicheByIdCoordinate(int $id)
    {
        $coordinate = $this->geographicCoordinateRepository->find($id);
        if (!$coordinate || !$coordinate->getFiche()) {
            return new JsonResponse(["message" => "Fiche introuvable"], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->ficheToJsonFormat->format($coordinate->getFiche()));
    }

    /**
     * @Route("/fiches", name="get_all_fiches",methods="GET")
     */
    public function getAllFiche()
    {
        return new JsonResponse(array_map([$this->ficheToJsonFormat, "format"], $this->ficheRepository->findAll()));
    }
}
