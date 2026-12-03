<?php

namespace App\Tests\Service;

use App\Entity\Competence;
use App\Entity\Product;
use App\Repository\CompetenceRepository;
use App\Repository\ProductRepository;
use App\Service\ContentDiagnostic;
use PHPUnit\Framework\TestCase;

class ContentDiagnosticTest extends TestCase
{
    public function testCompleteContentPassesEveryCheck(): void
    {
        $diagnostic = $this->diagnostic(
            [$this->product('Ninegate', 'Portail applicatif libre.', 'portail, SSO', '# Ninegate')],
            [
                $this->competence(Competence::CATEGORY_PRESENTATION, 'Cadoles est une SCOP.'),
                $this->competence(Competence::CATEGORY_EXCLUSION, 'Pas de génie civil'),
            ],
        )->build();

        $this->assertSame(1, $diagnostic['products']);
        $this->assertSame(['portail', 'SSO'], $diagnostic['keywords']);
        $this->assertSame([], array_filter($diagnostic['checks'], static fn (array $check): bool => !$check['ok']));
    }

    public function testFlagsProductsThatWeakenTheAnalyses(): void
    {
        $long = str_repeat('a', ContentDiagnostic::SCORING_DESCRIPTION_LIMIT + 1);
        $checks = $this->failed($this->diagnostic(
            [
                $this->product('Sans description', '  ', 'k', 'fiche'),
                $this->product('Trop long', $long, 'k', 'fiche'),
                $this->product('Sans mots-clés', 'ok', null, 'fiche'),
                $this->product('Sans fiche', 'ok', 'k', ''),
            ],
            [
                $this->competence(Competence::CATEGORY_PRESENTATION, 'Cadoles'),
                $this->competence(Competence::CATEGORY_EXCLUSION, 'Pas de voirie'),
            ],
        ));

        $this->assertSame([
            'Chaque produit a une description courte' => ['Sans description'],
            'Les descriptions courtes tiennent en 300 caractères' => ['Trop long (301 caractères)'],
            'Chaque produit a des mots-clés' => ['Sans mots-clés'],
            'Chaque produit a une fiche' => ['Sans fiche'],
        ], $checks);
    }

    public function testDescriptionAtTheLimitIsNotFlagged(): void
    {
        $exact = str_repeat('é', ContentDiagnostic::SCORING_DESCRIPTION_LIMIT);
        $checks = $this->failed($this->diagnostic(
            [$this->product('Pile', $exact, 'k', 'fiche')],
            [
                $this->competence(Competence::CATEGORY_PRESENTATION, 'Cadoles'),
                $this->competence(Competence::CATEGORY_EXCLUSION, 'Pas de voirie'),
            ],
        ));

        $this->assertSame([], $checks);
    }

    public function testFlagsMissingPresentationAndExclusions(): void
    {
        $diagnostic = $this->diagnostic(
            [$this->product('Ninegate', 'ok', 'k', 'fiche')],
            [$this->competence(Competence::CATEGORY_SAVOIR_FAIRE, 'Développement'), $this->competence(Competence::CATEGORY_EXCLUSION, '  ')],
        );

        $this->assertSame([
            'L\'entreprise est présentée' => ['Aucune présentation active'],
            'Des exclusions sont déclarées' => ['Aucune exclusion active'],
        ], $this->failed($diagnostic));
        $this->assertSame(1, $diagnostic->build()['competences'][Competence::CATEGORY_SAVOIR_FAIRE]);
    }

    public function testEmptyCatalogueIsReported(): void
    {
        $checks = $this->failed($this->diagnostic([], [
            $this->competence(Competence::CATEGORY_PRESENTATION, 'Cadoles'),
            $this->competence(Competence::CATEGORY_EXCLUSION, 'Pas de voirie'),
        ]));

        $this->assertSame(['Chaque produit a une description courte'], array_keys($checks));
    }

    public function testKeywordsAreDeduplicatedIgnoringCase(): void
    {
        $diagnostic = $this->diagnostic([
            $this->product('A', 'ok', 'IA, portail', 'fiche'),
            $this->product('B', 'ok', 'ia , Hébergement,', 'fiche'),
        ], [])->build();

        $this->assertSame(['IA', 'portail', 'Hébergement'], $diagnostic['keywords']);
    }

    /**
     * @return array<string, string[]> éléments en défaut, par titre de point de contrôle
     */
    private function failed(ContentDiagnostic $diagnostic): array
    {
        $failed = [];
        foreach ($diagnostic->build()['checks'] as $check) {
            if (!$check['ok']) {
                $failed[$check['title']] = $check['items'];
            }
        }

        return $failed;
    }

    /**
     * @param Product[]    $products
     * @param Competence[] $competences
     */
    private function diagnostic(array $products, array $competences): ContentDiagnostic
    {
        $productRepository = $this->createStub(ProductRepository::class);
        $productRepository->method('findAll')->willReturn($products);
        $competenceRepository = $this->createStub(CompetenceRepository::class);
        $competenceRepository->method('findActiveOrdered')->willReturn($competences);

        return new ContentDiagnostic($productRepository, $competenceRepository);
    }

    private function product(string $name, ?string $description, ?string $keywords, ?string $fiche): Product
    {
        $product = new Product();
        $product->setName($name);
        $product->setDescription($description);
        $product->setKeywords($keywords);
        $product->setFiche($fiche);

        return $product;
    }

    private function competence(string $category, string $label): Competence
    {
        $competence = new Competence();
        $competence->setCategory($category);
        $competence->setLabel($label);

        return $competence;
    }
}
