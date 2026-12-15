<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\PublicItem;

use App\Domain\Exception\EquipmentException;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\ShortCode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The short URL in the QR code of a unit (ADR 0029). It redirects to the public page of the unit, on the main host, so
 * that the sessions, the CSRF tokens and the cookies stay on one host. The route accepts the exact code only: a code in
 * lowercase answers 404.
 */
#[Route('/U/{code}', name: 'short_code', requirements: ['code' => ShortCode::PATTERN], methods: ['GET'])]
final readonly class RedirectShortCode
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'SHORT_URL_HOST')]
        private string $shortUrlHost,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
    ) {
    }

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        try {
            $unit = $this->equipmentRepository->getUnitByShortCode(new ShortCode($code));
        } catch (EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $path = $this->urls->generate('public_item_unit', [
            'slug' => $unit->equipment->association->slug->value,
            'id' => (string) $unit->equipment->id,
            'unitId' => (string) $unit->id,
        ]);
        $onShortHost = '' !== $this->shortUrlHost && 0 === strcasecmp($request->getHost(), $this->shortUrlHost);

        return new RedirectResponse($onShortHost ? rtrim($this->defaultUri, '/').$path : $path);
    }
}
