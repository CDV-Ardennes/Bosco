<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\Inventory;

use App\Application\Inventory\UpdateInventorySheet;
use App\Domain\Exception\EquipmentException;
use App\Domain\Exception\InventoryException;
use App\Domain\Model\Association;
use App\Domain\Model\Inventory;
use App\Domain\Model\User;
use App\Domain\ValueObject\Id\InventorySheetId;
use App\Infrastructure\Controller\Flash;
use App\Infrastructure\Form\InventorySheetData;
use App\Infrastructure\Form\InventorySheetType;
use App\Infrastructure\Form\UploadedPhoto;
use App\Infrastructure\Security\AssociationVoter;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Shows a sheet. A draft of a session in progress can be changed, validated or deleted; a validated sheet is final.
 */
#[Route(
    '/{slug}/materiel/{id}/inventaires/{inventoryId}/fiches/{sheetId}',
    name: 'inventory_sheet_edit',
    requirements: ['slug' => Requirement::ASCII_SLUG, 'id' => Requirement::UUID, 'inventoryId' => Requirement::UUID, 'sheetId' => Requirement::UUID],
    methods: ['GET', 'POST'],
)]
#[IsGranted(AssociationVoter::MEMBER, subject: 'association')]
final readonly class EditInventorySheet
{
    public function __construct(
        private Flash $flash,
        private UpdateInventorySheet $updateSheet,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private Environment $twig,
    ) {
    }

    public function __invoke(Association $association, string $id, Inventory $inventory, string $sheetId, Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $sheet = $inventory->sheet(new InventorySheetId($sheetId));
        } catch (InventoryException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }
        $form = null;
        if ($inventory->isInProgress() && $sheet->isDraft()) {
            $data = InventorySheetData::fromSheet($sheet);
            $form = $this->formFactory->create(InventorySheetType::class, $data, [
                'processing_mode' => $inventory->equipment->category->processingMode,
                'states' => $data->stateChoices(),
                'current_quantity' => $inventory->equipment->quantity,
            ])->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $validateButton = $form->get('validate');
                \assert($validateButton instanceof ClickableInterface);
                $validate = $validateButton->isClicked();
                $photo = UploadedPhoto::from($data->photo);

                try {
                    ($this->updateSheet)(
                        $association->id,
                        $inventory->id,
                        $sheet->id,
                        $data->quantity,
                        $data->resultState(),
                        $data->comment,
                        $photo,
                        $validate,
                        $user,
                    );
                    $this->flash->success($validate ? 'inventory.flash.sheet_validated' : 'inventory.flash.sheet_saved');

                    return new RedirectResponse($this->urls->generate('inventory_show', [
                        'slug' => $association->slug->value,
                        'id' => $id,
                        'inventoryId' => (string) $inventory->id,
                    ]), Response::HTTP_SEE_OTHER);
                } catch (EquipmentException|InventoryException) {
                    $form->addError(new FormError($this->translator->trans('inventory.flash.sheet_refused')));
                }
            }
        }

        return new Response(
            $this->twig->render('inventory/sheet.html.twig', [
                'association' => $association,
                'equipment' => $inventory->equipment,
                'inventory' => $inventory,
                'sheet' => $sheet,
                'form' => $form?->createView(),
            ]),
            $form?->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }
}
