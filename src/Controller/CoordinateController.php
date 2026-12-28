<?php

namespace App\Controller;

use App\Repository\FicheRepository;
use App\Entity\GeographicCoordinate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use App\Repository\GeographicCoordinateRepository;
use App\Services\FicheToJsonFormat;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class CoordinateController extends AbstractController
{
    protected $coordinateRepository;
    protected $ficheRepository;
    protected $ficheToJsonFormat;

    public function __construct(GeographicCoordinateRepository $geographicCoordinateRepository, FicheRepository $ficheRepository, FicheToJsonFormat $ficheToJsonFormat)
    {
        $this->coordinateRepository = $geographicCoordinateRepository;
        $this->ficheRepository = $ficheRepository;
        $this->ficheToJsonFormat = $ficheToJsonFormat;
    }
    /**
     * @Route("/coordinates", name="app_coordinate")
     */
    public function getAllCoordinates()
    {
        $coordinates = $this->coordinateRepository->findAll();
        $json = [];
        foreach ($coordinates as $key => $value) {
            /** @var GeographicCoordinate */
            $value;
            $json[] = ["id" => $value->getId(), "latitude" => floatval($value->getLattitude()), "longitude" => floatval($value->getLongitude())];
        }
        return new JsonResponse($json, Response::HTTP_OK);
    }

    /**
     * @Route("/coordinates/by_current_position/radius", name="coordiante_around_user_by_radius_meter", methods="POST")
     */
    public function getCoordinateFromRadiusMeter(Request $request)
    {
        $params = json_decode($request->getContent(), true);
        $latitude = $params["coordinates"]["latitude"] ?? null;
        $longitude = $params["coordinates"]["longitude"] ?? null;
        $radius = $params["radius"] ?? null;

        if (!is_numeric($latitude) || !is_numeric($longitude) || !is_numeric($radius) || $radius <= 0) {
            return new JsonResponse(["message" => "Position ou rayon invalide"], Response::HTTP_BAD_REQUEST);
        }

        $ids = $this->coordinateRepository->findFicheIdsWithinRadius((float) $latitude, (float) $longitude, (float) $radius);
        $fiches = [];
        foreach ($this->ficheRepository->findBy(["id" => $ids]) as $fiche) {
            $fiches[$fiche->getId()] = $this->ficheToJsonFormat->format($fiche);
        }

        // findBy ne garde pas l'ordre : on le rétablit, du plus proche au plus loin.
        return new JsonResponse(array_map(fn ($id) => $fiches[$id], $ids));
    }
}
