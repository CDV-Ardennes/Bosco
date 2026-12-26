<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\PublicItem;

use App\Domain\Exception\AssociationException;
use App\Domain\Exception\EquipmentException;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\ShortCode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The short URL in the QR code of an equipment or of a unit (ADR 0029). It redirects to the public page of the item, on
 * the main host, so that the sessions, the CSRF tokens and the cookies stay on one host. The routes accept the exact
 * code only: a code in lowercase answers 404. So does the code of a deactivated association (ADR 0035).
 */
#[Route('/E/{code}', name: 'short_code_equipment', requirements: ['code' => ShortCode::PATTERN], methods: ['GET'])]
#[Route('/U/{code}', name: 'short_code_unit', requirements: ['code' => ShortCode::PATTERN], methods: ['GET'])]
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
            $path = 'short_code_equipment' === $request->attributes->get('_route')
                ? $this->equipmentPath(new ShortCode($code))
                : $this->unitPath(new ShortCode($code));
        } catch (AssociationException|EquipmentException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $onShortHost = '' !== $this->shortUrlHost && 0 === strcasecmp($request->getHost(), $this->shortUrlHost);

        return new RedirectResponse($onShortHost ? rtrim($this->defaultUri, '/').$path : $path);
    }

    private function equipmentPath(ShortCode $code): string
    {
        $equipment = $this->equipmentRepository->getByShortCode($code);

        return $this->urls->generate('public_item', [
            'slug' => self::activeSlug($equipment->association),
            'id' => (string) $equipment->id,
        ]);
    }

    private function unitPath(ShortCode $code): string
    {
        $unit = $this->equipmentRepository->getUnitByShortCode($code);

        return $this->urls->generate('public_item_unit', [
            'slug' => self::activeSlug($unit->equipment->association),
            'id' => (string) $unit->equipment->id,
            'unitId' => (string) $unit->id,
        ]);
    }

    /**
     * @throws AssociationException when the association is deactivated
     */
    private static function activeSlug(Association $association): string
    {
        return $association->isActive() ? $association->slug->value : throw AssociationException::deactivated($association->id);
    }
}
