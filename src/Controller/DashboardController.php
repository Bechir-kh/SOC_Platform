<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('dashboard/index.html.twig', [
            'incidents' => [
                [
                    'id' => 'INC-2847',
                    'title' => 'Unusual outbound traffic detected',
                    'category' => 'Network',
                    'severity' => 'Critical',
                    'status' => 'Investigating',
                    'assignee' => 'Sarah Chen',
                    'initials' => 'SC',
                    'time' => '4 min ago',
                ],
                [
                    'id' => 'INC-2846',
                    'title' => 'Multiple failed authentication attempts',
                    'category' => 'Identity',
                    'severity' => 'High',
                    'status' => 'Open',
                    'assignee' => 'Alex Morgan',
                    'initials' => 'AM',
                    'time' => '18 min ago',
                ],
                [
                    'id' => 'INC-2845',
                    'title' => 'Potentially malicious PowerShell execution',
                    'category' => 'Endpoint',
                    'severity' => 'High',
                    'status' => 'Investigating',
                    'assignee' => 'Jordan Lee',
                    'initials' => 'JL',
                    'time' => '36 min ago',
                ],
                [
                    'id' => 'INC-2844',
                    'title' => 'Suspicious attachment reported by user',
                    'category' => 'Email',
                    'severity' => 'Medium',
                    'status' => 'Open',
                    'assignee' => 'Unassigned',
                    'initials' => '—',
                    'time' => '1 hr ago',
                ],
                [
                    'id' => 'INC-2843',
                    'title' => 'Endpoint protection agent disabled',
                    'category' => 'Endpoint',
                    'severity' => 'Medium',
                    'status' => 'Resolved',
                    'assignee' => 'Sam Rivera',
                    'initials' => 'SR',
                    'time' => '2 hr ago',
                ],
            ],
        ]);
    }
}
