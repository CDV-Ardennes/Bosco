<?php
declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Twig\Environment;

/**
 * Makes a PDF document from a Twig template with Gotenberg, during the request, and streams it to the browser, which
 * shows it inline (ADR 0032). When Gotenberg doesn't answer, answers with an error or takes too long, the user gets a
 * page that says so, with a 503 status.
 */
final readonly class PdfDocuments
{
    public function __construct(
        private GotenbergPdfInterface $gotenberg,
        private Environment $twig,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @param string               $fileName  without the ".pdf" extension
     * @param string               $backUrl   the page that the error page links back to
     * @param string               $backLabel the name of that page, for the link
     */
    public function stream(string $template, array $context, string $fileName, string $backUrl, string $backLabel): Response
    {
        try {
            // stream() waits for the status of Gotenberg, so a failure throws here, before the response starts.
            return $this->gotenberg->html()
                ->content($template, $context)
                ->fileName($fileName)
                ->generate()
                ->stream();
        } catch (ClientException|HttpClientException $e) {
            // The version check of the bundle calls Gotenberg before the conversion, and throws the errors of the
            // HTTP client as they are.
            $this->logger->error('Gotenberg could not make the PDF "{file_name}".', ['file_name' => $fileName, 'exception' => $e]);

            return new Response($this->twig->render('pdf/unavailable.html.twig', [
                'back_url' => $backUrl,
                'back_label' => $backLabel,
            ]), Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }
}
