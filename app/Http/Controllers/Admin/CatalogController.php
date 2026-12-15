<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\AdminCatalog;
use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Requests\Admin\CreditPackageRequest;
use App\Http\Requests\Admin\SystemToneRequest;
use App\Http\Requests\Admin\TemplateRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin Templates, Categories, Tones and Credit Packages (HLD A7, B5.1, B5.2). Pages render the
 * whole list (the catalog is small); changes answer JSON and the page reloads its props.
 */
class CatalogController extends Controller
{
    public function __construct(private AdminCatalog $catalog) {}

    public function templates(Request $request): Response
    {
        return Inertia::render('admin/Templates', [
            'tab' => $request->query('tab') === 'categories' ? 'categories' : 'templates',
            ...$this->catalog->templatesPage(),
            'limits' => ['descriptionMax' => AdminCatalog::DESCRIPTION_MAX, 'promptMax' => AdminCatalog::PROMPT_MAX],
        ]);
    }

    public function tones(): Response
    {
        return Inertia::render('admin/Tones', [
            'tones' => $this->catalog->tonesPage(),
            'limits' => ['styleMax' => AdminCatalog::STYLE_MAX],
        ]);
    }

    public function packages(): Response
    {
        return Inertia::render('admin/Packages', ['packages' => $this->catalog->packagesPage()]);
    }

    public function storeTemplate(TemplateRequest $request): JsonResponse
    {
        $template = $this->catalog->saveTemplate(null, $request->fields(), $request->user());

        return $this->saved('Template created', $template);
    }

    public function updateTemplate(TemplateRequest $request, Template $template): JsonResponse
    {
        return $this->saved('Template saved', $this->catalog->saveTemplate($template, $request->fields(), $request->user()));
    }

    public function storeCategory(CategoryRequest $request): JsonResponse
    {
        return $this->saved('Category created', $this->catalog->saveCategory(null, $request->fields(), $request->user()));
    }

    public function updateCategory(CategoryRequest $request, TemplateCategory $category): JsonResponse
    {
        return $this->saved('Category saved', $this->catalog->saveCategory($category, $request->fields(), $request->user()));
    }

    public function storeTone(SystemToneRequest $request): JsonResponse
    {
        return $this->saved('Tone created', $this->catalog->saveTone(null, $request->fields(), $request->user()));
    }

    public function updateTone(SystemToneRequest $request, SystemTone $tone): JsonResponse
    {
        return $this->saved('Tone saved', $this->catalog->saveTone($tone, $request->fields(), $request->user()));
    }

    public function storePackage(CreditPackageRequest $request): JsonResponse
    {
        return $this->saved('Package created', $this->catalog->savePackage(null, $request->fields(), $request->user()));
    }

    public function updatePackage(CreditPackageRequest $request, CreditPackage $package): JsonResponse
    {
        return $this->saved('Package saved', $this->catalog->savePackage($package, $request->fields(), $request->user()));
    }

    public function setActive(Request $request, string $kind, int $id): JsonResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        $this->catalog->setActive($kind, $this->find($kind, $id), (bool) $active, $request->user());

        return response()->json(['message' => $active ? 'Activated' : 'Deactivated']);
    }

    public function reorder(Request $request, string $kind): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer', 'distinct']])['ids'];

        try {
            $this->catalog->reorder($kind, array_map('intval', array_values($ids)), $request->user());
        } catch (CatalogException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['message' => 'Order saved']);
    }

    public function destroy(Request $request, string $kind, int $id): JsonResponse
    {
        try {
            $this->catalog->remove($kind, $this->find($kind, $id), $request->user());
        } catch (CatalogException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['message' => 'Deleted']);
    }

    private function find(string $kind, int $id): Model
    {
        /** @var class-string<Model> $class */
        $class = AdminCatalog::KINDS[$kind][0];

        return $class::query()->findOrFail($id);
    }

    private function saved(string $message, Model $item): JsonResponse
    {
        return response()->json(['message' => $message, 'id' => $item->getKey()]);
    }
}
