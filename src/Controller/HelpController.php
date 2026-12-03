<?php

namespace App\Controller;

use App\Controller\Trait\LayoutRenderTrait;
use App\Service\ContentDiagnostic;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HelpController extends AbstractController
{
    use LayoutRenderTrait;

    /**
     * Page d'aide : ce que l'IA reçoit pour noter un marché, répondre dans le
     * chat et rédiger le rapport. Les limites qu'elle affiche sont décrites
     * dans doc/analyses.md, à tenir à jour avec le code.
     */
    #[Route('/user/aide', name: 'app_help')]
    public function analyse(ContentDiagnostic $diagnostic): Response
    {
        return $this->renderLayout('help/analyse.html.twig', 'Comprendre les analyses', [
            'usesidebar' => false,
            'maxwidth' => 1120,
            'diagnostic' => $diagnostic->build(),
        ]);
    }
}
