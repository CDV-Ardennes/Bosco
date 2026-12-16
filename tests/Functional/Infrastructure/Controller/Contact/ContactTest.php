<?php
declare(strict_types=1);

namespace App\Tests\Functional\Infrastructure\Controller\Contact;

use App\Infrastructure\DataFixtures\Factory\AssociationFactory;
use App\Infrastructure\DataFixtures\Factory\UserFactory;
use App\Tests\Support\FakeHCaptchaClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Mime\Email;

/**
 * The contact form of the platform (ADR 0031). hCaptcha is replaced by FakeHCaptchaClient.
 */
final class ContactTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test, and the rate limiter
        // keeps its state between the requests.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testAnAnonymousVisitorOpensTheForm(): void
    {
        $this->client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Contacter l’équipe de Bosco');
        self::assertSelectorTextSame('label[for="contact_name"]', 'Nom');
        self::assertSelectorTextSame('label[for="contact_email"]', 'E-mail');
        self::assertSelectorTextSame('label[for="contact_subject_0"]', 'Inscrire mon association');
        self::assertSelectorTextContains('label[for="contact_association"]', 'Nom de l’association');
        self::assertSelectorTextSame('label[for="contact_message"]', 'Message');
        self::assertSelectorExists('.h-captcha[data-sitekey="10000000-ffff-ffff-ffff-000000000001"]');
        self::assertSelectorExists('script[src="https://js.hcaptcha.com/1/api.js?hl=fr"]');
        self::assertCheckboxNotChecked('contact[subject]', 'inscription');
    }

    public function testALoggedInUserOpensTheSameForm(): void
    {
        $association = AssociationFactory::createOne();
        $this->client->loginUser(UserFactory::createOne(['association' => $association]));

        $this->client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Contacter l’équipe de Bosco');
        self::assertSelectorExists('.h-captcha');
    }

    public function testTheQueryParameterSelectsTheSubject(): void
    {
        $this->client->request('GET', '/contact?sujet=inscription');
        self::assertCheckboxChecked('contact[subject]', 'inscription');

        $this->client->request('GET', '/contact?sujet=inconnu');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('input[name="contact[subject]"]:checked');
    }

    public function testTheFormShowsThePrivacyNotice(): void
    {
        $this->client->request('GET', '/contact');

        self::assertSelectorTextContains('.contact-privacy', 'Votre message est envoyé par e-mail à l’équipe de Bosco, qui s’en sert uniquement pour vous répondre. Il n’est pas conservé sur la plateforme.');
        self::assertSelectorTextContains('.contact-privacy', 'Ce formulaire est protégé par hCaptcha, un service tiers qui vérifie que vous n’êtes pas un robot.');
        self::assertSelectorExists('.contact-privacy a[href="https://www.hcaptcha.com/privacy"]');
        self::assertSelectorExists('.contact-privacy a[href="https://www.hcaptcha.com/terms"]');
        self::assertSelectorNotExists('.contact-privacy input[type="checkbox"]');
    }

    public function testAValidMessageIsSentToTheTeam(): void
    {
        self::mockTime('2026-12-16 14:30:00');

        $this->send(['contact[association]' => '  Club de voile  ']);

        self::assertResponseRedirects('/contact/merci', 303);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'To', 'contact@bosco.localhost');
        self::assertEmailHeaderSame($email, 'From', 'Bosco <notifications@bosco.localhost>');
        self::assertEmailHeaderSame($email, 'Reply-To', 'camille@example.com');
        self::assertEmailHeaderSame($email, 'Subject', '[Bosco] Question : Club de voile');
        foreach (['Camille Martin', 'camille@example.com', 'Question', 'Club de voile', '16/12/2026 14:30', 'Comment ajouter un membre ?'] as $text) {
            self::assertEmailTextBodyContains($email, $text);
            self::assertEmailHtmlBodyContains($email, $text);
        }

        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Message envoyé');
        self::assertSelectorTextSame('[role="status"]', 'Votre message a été envoyé. Nous vous répondrons à l’adresse indiquée.');
    }

    public function testTheTitleHasTheNameOfTheSenderWithoutAssociation(): void
    {
        $this->send(['contact[subject]' => 'inscription', 'contact[association]' => '']);

        self::assertResponseRedirects('/contact/merci', 303);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHeaderSame($email, 'Subject', '[Bosco] Inscrire mon association : Camille Martin');
        self::assertEmailTextBodyContains($email, 'Association : -');
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('invalidFields')]
    public function testAnInvalidFieldSendsNothing(array $values, string $field, string $error): void
    {
        $this->send($values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#'.$field.'_error1', $error);
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function invalidFields(): iterable
    {
        yield 'empty name' => [['contact[name]' => '  '], 'contact_name', 'Cette valeur ne doit pas être vide.'];
        yield 'long name' => [['contact[name]' => str_repeat('a', 101)], 'contact_name', '100 caractères'];
        yield 'empty email' => [['contact[email]' => ''], 'contact_email', 'Cette valeur ne doit pas être vide.'];
        yield 'invalid email' => [['contact[email]' => 'not an email'], 'contact_email', 'Adresse e-mail invalide.'];
        yield 'long association' => [['contact[association]' => str_repeat('a', 151)], 'contact_association', '150 caractères'];
        yield 'empty message' => [['contact[message]' => ' '], 'contact_message', 'Cette valeur ne doit pas être vide.'];
        yield 'long message' => [['contact[message]' => str_repeat('a', 5001)], 'contact_message', '5000 caractères'];
    }

    public function testAMissingSubjectSendsNothing(): void
    {
        $form = $this->form();
        $form->remove('contact[subject]');
        $this->post($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#contact_subject_error1', 'Choisissez un sujet.');
        self::assertEmailCount(0);
    }

    public function testAFailedCaptchaSendsNothing(): void
    {
        $this->send([], 'wrong-answer');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#contact_captcha_error1', 'La vérification anti-robot a échoué. Recommencez.');
        self::assertEmailCount(0);
    }

    public function testAMissingCaptchaSendsNothing(): void
    {
        $this->send([], null);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#contact_captcha_error1', 'Faites la vérification anti-robot.');
        self::assertEmailCount(0);
    }

    public function testTheFourthMessageIn15MinutesIsRefused(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->send();
            self::assertResponseRedirects('/contact/merci', 303);
        }
        $this->send();

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextSame('h1', 'Trop de messages');
        self::assertSelectorTextSame('[role="alert"]', 'Vous avez envoyé plusieurs messages en peu de temps. Réessayez dans quelques minutes.');
        self::assertEmailCount(3);

        // Opening the form is not limited.
        $this->client->request('GET', '/contact');
        self::assertResponseIsSuccessful();
    }

    public function testThePublicFooterLinksToTheForm(): void
    {
        $this->client->request('GET', '/contact');

        self::assertSelectorExists('footer a[href="/contact"]');
        self::assertSelectorExists('footer a[href="https://github.com/CDV-Ardennes/Bosco"]');
        self::assertSelectorExists('footer a[href="https://www.cdv-ardennes.fr"]');
    }

    /**
     * Posts the form with valid values and the given overrides.
     *
     * @param array<string, string> $overrides
     */
    private function send(array $overrides = [], ?string $captcha = FakeHCaptchaClient::VALID_RESPONSE): void
    {
        $this->post($this->form($overrides), $captcha);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function form(array $overrides = []): Form
    {
        return $this->client->request('GET', '/contact')->selectButton('Envoyer le message')->form($overrides + [
            'contact[name]' => 'Camille Martin',
            'contact[email]' => 'camille@example.com',
            'contact[subject]' => 'question',
            'contact[association]' => 'Club de voile',
            'contact[message]' => 'Comment ajouter un membre ?',
        ]);
    }

    /**
     * Posts the form with the answer of the hCaptcha widget, which its script adds to the form in a browser.
     */
    private function post(Form $form, ?string $captcha = FakeHCaptchaClient::VALID_RESPONSE): void
    {
        $this->client->request('POST', '/contact', $form->getPhpValues() + (null === $captcha ? [] : ['h-captcha-response' => $captcha]));
    }
}
