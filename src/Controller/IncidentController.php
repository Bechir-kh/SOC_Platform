<?php

namespace App\Controller;

use App\Entity\Enum\IncidentSeverity;
use App\Entity\Incident;
use App\Entity\IncidentHistory;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class IncidentController extends AbstractController
{
    #[Route('/incidents', name: 'app_incident_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('create-incident', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Your form expired. Please try again.');

            return $this->redirectToRoute('app_home');
        }

        $title = trim($request->request->getString('title'));
        $description = trim($request->request->getString('description'));
        $severity = IncidentSeverity::tryFrom($request->request->getString('severity'));
        $categoryId = filter_var($request->request->getString('category'), FILTER_VALIDATE_INT);

        if ('' === $title || strlen($title) > 180 || '' === $description || strlen($description) > 10000 || null === $severity || false === $categoryId) {
            $this->addFlash('error', 'Enter a title, description, valid severity, and category to create an incident.');

            return $this->redirectToRoute('app_home');
        }

        $category = $entityManager->find(\App\Entity\Category::class, $categoryId);
        $user = $this->getUser();
        if (null === $category || !$user instanceof User) {
            $this->addFlash('error', 'The selected category is unavailable. Please try again.');

            return $this->redirectToRoute('app_home');
        }

        $incident = new Incident($title, $description, $severity, $category, $user);
        $entityManager->persist($incident);
        $entityManager->persist(new IncidentHistory('CREATED', null, 'OPEN', $incident, $user));
        $entityManager->flush();

        $this->addFlash('success', sprintf('Incident INC-%04d was created.', $incident->getId()));

        return $this->redirectToRoute('app_home');
    }
}
