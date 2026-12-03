<?php

namespace App\Service;

use App\Entity\Competence;
use App\Entity\Product;
use App\Repository\CompetenceRepository;
use App\Repository\ProductRepository;

/**
 * Relit les contenus que l'IA reçoit (catalogue produits, compétences) et
 * signale ce qui affaiblit les analyses. Alimente la page d'aide /user/aide.
 */
class ContentDiagnostic
{
    /**
     * Longueur de la description courte lue pour noter un marché : au-delà,
     * l'agent coupe (maxProductDescriptionRunes, agent-go/internal/flow/flow.go).
     * C'est aussi la longueur que visent les générateurs de description.
     */
    public const SCORING_DESCRIPTION_LIMIT = 300;

    public function __construct(
        private ProductRepository $productRepository,
        private CompetenceRepository $competenceRepository,
    ) {
    }

    /**
     * @return array{
     *     products: int,
     *     competences: array<string, int>,
     *     keywords: string[],
     *     checks: list<array{ok: bool, title: string, detail: string, items: string[], route: string}>
     * }
     */
    public function build(): array
    {
        /** @var Product[] $products */
        $products = $this->productRepository->findAll();

        $noDescription = [];
        $longDescription = [];
        $noKeywords = [];
        $noFiche = [];
        $keywords = [];
        foreach ($products as $product) {
            $name = $product->getName() ?? '?';
            $description = trim($product->getDescription() ?? '');
            if ('' === $description) {
                $noDescription[] = $name;
            } elseif (mb_strlen($description) > self::SCORING_DESCRIPTION_LIMIT) {
                $longDescription[] = sprintf('%s (%d caractères)', $name, mb_strlen($description));
            }
            if ('' === trim($product->getKeywords() ?? '')) {
                $noKeywords[] = $name;
            }
            if ('' === trim($product->getFiche() ?? '')) {
                $noFiche[] = $name;
            }
            foreach (explode(',', $product->getKeywords() ?? '') as $keyword) {
                $keyword = trim($keyword);
                if ('' !== $keyword) {
                    $keywords[mb_strtolower($keyword)] ??= $keyword;
                }
            }
        }

        $competences = array_fill_keys(array_keys(Competence::CATEGORIES), 0);
        foreach ($this->competenceRepository->findActiveOrdered() as $competence) {
            if ('' !== trim((string) $competence->getLabel()) && isset($competences[$competence->getCategory()])) {
                ++$competences[$competence->getCategory()];
            }
        }

        return [
            'products' => count($products),
            'competences' => $competences,
            'keywords' => array_values($keywords),
            'checks' => [
                $this->check(
                    $noDescription,
                    'Chaque produit a une description courte',
                    'Sans description courte, l\'IA note le marché sur le seul nom du produit, ses mots-clés et ses secteurs.',
                    'app_product_list',
                    0 === count($products) ? 'Aucun produit dans le catalogue : aucun marché ne peut être détecté ni noté.' : null,
                ),
                $this->check(
                    $longDescription,
                    sprintf('Les descriptions courtes tiennent en %d caractères', self::SCORING_DESCRIPTION_LIMIT),
                    sprintf('Pour noter un marché, l\'IA ne lit que les %d premiers caractères : la suite est coupée. Placez l\'essentiel au début.', self::SCORING_DESCRIPTION_LIMIT),
                    'app_product_list',
                ),
                $this->check(
                    $noKeywords,
                    'Chaque produit a des mots-clés',
                    'Les mots-clés décident des marchés qui remontent du BOAMP. Quand le champ est vide, l\'IA les déduit de la fiche au prochain passage : relisez alors ce qu\'elle a proposé.',
                    'app_product_list',
                ),
                $this->check(
                    $noFiche,
                    'Chaque produit a une fiche',
                    'La fiche est ce que l\'IA ouvre dans le chat et le rapport pour argumenter. Sans elle, il ne lui reste que la description courte.',
                    'app_product_list',
                ),
                $this->check(
                    0 === $competences[Competence::CATEGORY_PRESENTATION] ? ['Aucune présentation active'] : [],
                    'L\'entreprise est présentée',
                    'La présentation situe l\'entreprise (taille, métier, implantation) : le rapport s\'en sert pour juger si un marché est tenable.',
                    'app_competence',
                ),
                $this->check(
                    0 === $competences[Competence::CATEGORY_EXCLUSION] ? ['Aucune exclusion active'] : [],
                    'Des exclusions sont déclarées',
                    '« Ce que nous ne faisons pas » est le moyen le plus direct d\'écarter les marchés hors sujet qui partagent nos mots-clés.',
                    'app_competence',
                ),
            ],
        ];
    }

    /**
     * @param string[] $items éléments en défaut ; liste vide = point conforme
     *
     * @return array{ok: bool, title: string, detail: string, items: string[], route: string}
     */
    private function check(array $items, string $title, string $detail, string $route, ?string $blocking = null): array
    {
        if (null !== $blocking) {
            $items = [$blocking];
        }

        return [
            'ok' => [] === $items,
            'title' => $title,
            'detail' => $detail,
            'items' => $items,
            'route' => $route,
        ];
    }
}
