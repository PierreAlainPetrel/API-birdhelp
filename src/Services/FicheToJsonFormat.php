<?php

namespace App\Services;

use App\Entity\Animal;
use App\Entity\Fiche;
use App\Entity\GeographicCoordinate;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\HealthStatusRepository;
use App\Repository\UserRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;

class FicheToJsonFormat
{
    protected $categoryRepository;
    protected $healthStatusRepository;
    protected $helperRepository;

    public function __construct(HealthStatusRepository $healthStatusRepository, CategoryRepository $categoryRepository, UserRepository $helper)
    {
        $this->categoryRepository = $categoryRepository;
        $this->healthStatusRepository = $healthStatusRepository;
        $this->helperRepository = $helper;
    }

    /**
     * L'email de l'auteur n'est volontairement pas renvoyé : ces données sont
     * lisibles par tous.
     */
    public function format(Fiche $fiche): array
    {
        $helper = $fiche->getHelper();
        $coordinate = $fiche->getCoordinate();

        return [
            "id" => $fiche->getId(),
            "helper" => [
                "id" => $helper->getId(),
                "FirstName" => $helper->getFirstName(),
                "LastName" => $helper->getLastName(),
            ],
            "animal" => [
                "id" => $fiche->getAnimal()->getId(),
                "color" => $fiche->getAnimal()->getColor() ?? "non-renseigner",
            ],
            "healthStatus" => $fiche->getHealthstatus()->getStatus(),
            "category" => $fiche->getCategory()->getName(),
            "date" => $fiche->getDate()->format("Y-m-d H:i:s"),
            "photo" => $fiche->getPhoto(),
            "description" => $fiche->getDescription(),
            "coordinates" => [
                "id" => $coordinate->getId(),
                "latitude" => floatval($coordinate->getLattitude()),
                "longitude" => floatval($coordinate->getLongitude()),
            ],
        ];
    }

    /**
     * @throws InvalidArgumentException si une donnée est absente ou invalide
     */
    public function jsonToFiche(array $params, EntityManagerInterface $em): Fiche
    {
        $email = $params["helper"]["Email"] ?? null;
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Email invalide");
        }
        try {
            $date = new DateTime($params["date"] ?? "now");
        } catch (Exception $e) {
            throw new InvalidArgumentException("Date invalide");
        }

        $fiche = (new Fiche)->setAnimal(new Animal)->setCoordinate(new GeographicCoordinate)->setDate($date);
        $this->fill($fiche, $params);

        $user = $this->helperRepository->findOneBy(["Email" => $email]);
        if (!$user) {
            $user = (new User)
                ->setEmail($email)
                ->setFirstName($params["helper"]["FirstName"] ?? "Non renseigner")
                ->setLastName($params["helper"]["LastName"] ?? "Non renseigner");
            $em->persist($user);
        }
        $fiche->setHelper($user);

        // Références croisées : la fiche doit exister avant sa coordonnée.
        $coordinate = $fiche->getCoordinate();
        $coordinate->setFiche($fiche);
        $em->persist($fiche->getAnimal());
        $em->persist($coordinate);
        $em->persist($fiche);
        $em->flush();

        return $fiche;
    }

    /**
     * @throws InvalidArgumentException si une donnée est absente ou invalide
     */
    public function updateFiche(Fiche $fiche, array $params): void
    {
        $this->fill($fiche, $params);
    }

    private function fill(Fiche $fiche, array $params): void
    {
        $category = $this->findOrFail($this->categoryRepository, $params["Animal"] ?? null, "Catégorie inconnue");
        $healthStatus = $this->findOrFail($this->healthStatusRepository, $params["healthstatus"] ?? null, "État de santé inconnu");

        [$longitude, $latitude] = array_pad(array_values((array) ($params["geographicCoordinate"] ?? [])), 2, null);
        if (!is_numeric($longitude) || !is_numeric($latitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            throw new InvalidArgumentException("Position invalide");
        }
        $color = $params["color"] ?? null;
        $description = $params["description"] ?? null;
        if (!is_string($color) || trim($color) === "" || mb_strlen($color) > 255 || !is_string($description) || trim($description) === "") {
            throw new InvalidArgumentException("Couleur ou description invalide");
        }
        $photo = $params["photo"] ?? null;
        if ($photo !== null && (!is_string($photo) || mb_strlen($photo) > 255 || !str_starts_with($photo, "https://"))) {
            throw new InvalidArgumentException("Adresse de photo invalide");
        }

        $fiche->getAnimal()->setCategorie($category)->setColor($color);
        $fiche->getCoordinate()
            ->setLattitude(strval($latitude))
            ->setLongitude(strval($longitude))
            ->setDiffDist($latitude + $longitude);
        $fiche->setCategory($category)->setHealthstatus($healthStatus)->setDescription($description);
        if ($photo !== null) {
            $fiche->setPhoto($photo);
        }
    }

    private function findOrFail($repository, $id, string $message)
    {
        $entity = is_int($id) ? $repository->find($id) : null;
        if (!$entity) {
            throw new InvalidArgumentException($message);
        }

        return $entity;
    }
}
