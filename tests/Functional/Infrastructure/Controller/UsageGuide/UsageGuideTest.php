<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\UsageGuide;

use App\Application\UsageGuide\AttachUsageGuide;
use App\Application\UsageGuide\Message\ExtractUsageGuideText;
use App\Domain\Model\Association;
use App\Domain\Model\Equipment;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Service\DocumentStorage;
use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\CategoryFactory;
use App\Infrastructure\DataFixtures\Factory\EquipmentFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * The usage guide of an equipment: the upload by the admins, the public file and the extraction of its text (ADR 0037).
 */
final class UsageGuideTest extends WebTestCase
{
    private const string GUIDE = __DIR__.'/../../../../../src/Application/Demo/notice-minibus.pdf';
    private const string SCANNED = __DIR__.'/../../../../Fixtures/pdf/scanned.pdf';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Association $association;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->association = AssociationFactory::createOne(['name' => 'Club de voile']);
        $this->admin = UserFactory::new()->associationAdmin()->create(['association' => $this->association]);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAnAdminAttachesReplacesAndRemovesAGuide(): void
    {
        $equipment = $this->equipment();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', $this->url($equipment));
        self::assertSelectorTextSame('#usage-guide-title + .empty', 'Aucune notice.');
        self::assertSelectorNotExists('.pdf-viewer');
        self::assertCount(0, $crawler->selectButton('Remplacer'));

        $this->upload($equipment, self::GUIDE, 'Ajouter la notice');
        self::assertResponseRedirects($this->url($equipment), 303);
        $first = $this->guidePath($equipment);
        self::assertNotNull($first);
        self::assertStringEqualsFile(self::GUIDE, $this->contents($first));
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('.pdf-viewer[data-pdf-viewer-url-value="'.$this->fileUrl($equipment).'"]');
        self::assertSame($this->fileUrl($equipment), $crawler->selectLink('Télécharger la notice')->attr('href'));

        $this->upload($equipment, self::SCANNED, 'Remplacer');
        self::assertResponseRedirects($this->url($equipment), 303);
        $second = $this->guidePath($equipment);
        self::assertNotNull($second);
        self::assertNotSame($first, $second);
        self::assertStringEqualsFile(self::SCANNED, $this->contents($second));
        self::assertFalse($this->exists($first), 'The replaced file is deleted.');

        $crawler = $this->client->request('GET', $this->url($equipment));
        $this->client->submit($crawler->filter('form[action="'.$this->url($equipment).'/notice/supprimer"]')->form());
        self::assertResponseRedirects($this->url($equipment), 303);
        self::assertNull($this->guidePath($equipment));
        self::assertFalse($this->exists($second));
        $this->client->followRedirect();
        self::assertSelectorTextSame('#usage-guide-title + .empty', 'Aucune notice.');
    }

    public function testAMemberReadsTheGuideButCannotChangeIt(): void
    {
        $equipment = $this->equipmentWithGuide();
        $path = $this->guidePath($equipment);
        $this->client->loginUser(UserFactory::createOne(['association' => $this->association]));

        $this->client->request('GET', $this->url($equipment));
        self::assertSelectorExists('.pdf-viewer');
        self::assertSelectorNotExists('input[type="file"]');
        self::assertSelectorNotExists('#remove-usage-guide');

        $this->assertTheChangesAreDenied($equipment);
        self::assertSame($path, $this->guidePath($equipment));
    }

    public function testTheDemoShowsTheGuideAndRefusesTheChanges(): void
    {
        $this->association = AssociationFactory::createOne(['name' => 'Ski club de Lanildut']);
        $equipment = $this->equipmentWithGuide();
        $this->client->loginUser(UserFactory::new()->associationAdmin()->create(['association' => $this->association]));

        $this->client->request('GET', $this->url($equipment));
        self::assertSelectorExists('.pdf-viewer');
        self::assertSelectorNotExists('input[type="file"]');

        $this->assertTheChangesAreDenied($equipment);
    }

    public function testAFileThatIsNotAPdfIsRefused(): void
    {
        $equipment = $this->equipment(ProcessingMode::Pooled);
        $this->client->loginUser($this->admin);

        $this->upload($equipment, $this->file('Ceci n’est pas un PDF.'), 'Ajouter la notice');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Envoyez un fichier PDF.');
        self::assertSelectorExists('#add-unit-title', 'The rest of the page is still there.');
        self::assertNull($this->guidePath($equipment));
        self::assertQueuedMessageCount(0, 'async');
    }

    public function testAFileOver20MbIsRefused(): void
    {
        $equipment = $this->equipment();
        $this->client->loginUser($this->admin);

        $this->upload($equipment, $this->file("%PDF-1.7\n".str_repeat(' ', 20_000_000)), 'Ajouter la notice');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Le fichier est trop volumineux');
        self::assertNull($this->guidePath($equipment));
    }

    public function testAnEmptyFormIsRefused(): void
    {
        $equipment = $this->equipment();
        $this->client->loginUser($this->admin);

        $this->upload($equipment, null, 'Ajouter la notice');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Choisissez un fichier PDF.');
    }

    public function testAnyoneReadsTheGuideFromThePageOfTheEquipmentAndOfItsUnits(): void
    {
        $equipment = $this->equipmentWithGuide(ProcessingMode::Pooled);

        foreach ([$this->publicUrl($equipment), $this->publicUrl($equipment).'/'.$equipment->units()[0]->id] as $url) {
            $crawler = $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('#public-item-usage-guide', 'Notice d’utilisation');
            self::assertSelectorExists('.pdf-viewer[data-pdf-viewer-url-value="'.$this->fileUrl($equipment).'"]');
            self::assertSame($this->fileUrl($equipment), $crawler->selectLink('Télécharger la notice')->attr('href'));
            self::assertSelectorNotExists('input[type="file"]');
        }

        $this->client->request('GET', $this->fileUrl($equipment));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringEqualsFile(self::GUIDE, $this->client->getInternalResponse()->getContent());
    }

    public function testAnEquipmentWithoutAGuideHasNoPublicSection(): void
    {
        $equipment = $this->equipment();

        $this->client->request('GET', $this->publicUrl($equipment));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#public-item-usage-guide');

        $this->client->request('GET', $this->fileUrl($equipment));
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param string $start the start of the text, empty when the guide has no readable text
     */
    #[TestWith([self::GUIDE, 'Minibus 9 places'])]
    #[TestWith([self::SCANNED, ''])]
    public function testTheTextIsExtractedAfterTheUpload(string $file, string $start): void
    {
        $equipment = $this->equipment();
        $this->client->loginUser($this->admin);
        $this->upload($equipment, $file, 'Ajouter la notice');
        $path = (string) $this->guidePath($equipment);
        self::assertQueuedMessageCount(1, 'async', ExtractUsageGuideText::class);

        self::consumeQueuedMessages('async');

        $content = $this->text($path);
        self::assertIsString($content);
        self::assertSame($start, mb_substr($content, 0, 16));
    }

    public function testAnUploadBeforeTheEndOfTheExtractionWins(): void
    {
        $equipment = $this->equipmentWithGuide();
        $first = (string) $this->guidePath($equipment);
        self::getContainer()->get(AttachUsageGuide::class)($this->association->id, $equipment->id, (string) file_get_contents(self::SCANNED));
        self::assertQueuedMessageCount(2, 'async', ExtractUsageGuideText::class);

        self::consumeQueuedMessages('async');

        self::assertFalse($this->text($first));
        self::assertSame('', $this->text((string) $this->guidePath($equipment)));
    }

    #[TestWith(['materiel'])]
    #[TestWith(['categories'])]
    public function testDeletingTheEquipmentOrItsCategoryDeletesTheFile(string $section): void
    {
        $equipment = $this->equipmentWithGuide();
        $path = (string) $this->guidePath($equipment);
        $this->client->loginUser($this->admin);
        $url = '/club-de-voile/'.$section.'/'.('materiel' === $section ? $equipment->id : $equipment->category->id);

        $crawler = $this->client->request('GET', $url);
        $this->client->submit($crawler->filter('form[action="'.$url.'/delete"]')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertFalse($this->exists($path));
    }

    private function assertTheChangesAreDenied(Equipment $equipment): void
    {
        foreach (['/notice', '/notice/supprimer'] as $action) {
            $this->client->request('POST', $this->url($equipment).$action, ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
            self::assertResponseStatusCodeSame(403, $action);
        }
    }

    private function upload(Equipment $equipment, ?string $path, string $button): void
    {
        $form = $this->client->request('GET', $this->url($equipment))->selectButton($button)->form();
        if (null !== $path) {
            $field = $form['usage_guide[file]'];
            \assert($field instanceof FileFormField);
            $field->upload($path);
        }
        $this->client->submit($form);
    }

    private function equipment(ProcessingMode $mode = ProcessingMode::Individual): Equipment
    {
        return EquipmentFactory::createOne([
            'category' => CategoryFactory::createOne(['association' => $this->association, 'processingMode' => $mode]),
            ...(ProcessingMode::Pooled === $mode ? ['unitLabels' => ['M1']] : []),
        ]);
    }

    private function equipmentWithGuide(ProcessingMode $mode = ProcessingMode::Individual): Equipment
    {
        $equipment = $this->equipment($mode);
        self::getContainer()->get(AttachUsageGuide::class)($this->association->id, $equipment->id, (string) file_get_contents(self::GUIDE));

        return $equipment;
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'guide').'.pdf';
        file_put_contents($path, $contents);

        return $path;
    }

    private function guidePath(Equipment $equipment): ?string
    {
        $this->em->clear();

        return self::getContainer()->get(EquipmentRepository::class)->get($this->association->id, $equipment->id)->usageGuidePath;
    }

    /**
     * The text of a guide, or false when there is no row for it.
     */
    private function text(string $path): mixed
    {
        return $this->em->getConnection()->fetchOne('SELECT content FROM usage_guide_text WHERE guide_path = ?', [$path]);
    }

    private function contents(string $path): string
    {
        return (string) stream_get_contents(self::getContainer()->get(DocumentStorage::class)->read($path));
    }

    private function exists(string $path): bool
    {
        try {
            self::getContainer()->get(DocumentStorage::class)->read($path);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function url(Equipment $equipment): string
    {
        return '/'.$this->association->slug->value.'/materiel/'.$equipment->id;
    }

    private function publicUrl(Equipment $equipment): string
    {
        return '/'.$this->association->slug->value.'/fiche/'.$equipment->id;
    }

    private function fileUrl(Equipment $equipment): string
    {
        return $this->publicUrl($equipment).'/notice.pdf';
    }
}
