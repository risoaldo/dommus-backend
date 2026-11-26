<?php

namespace App\Http\Controllers;

use App\Http\Requests\PropertyImagesRequest;
use App\Http\Resources\PropertyImageResource;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Services\ImageStorage;
use App\Services\PropertyService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Fotos do anúncio (seção 8.5).
 */
#[Group('Fotos', 'Fotos dos anúncios.', weight: 4)]
class PropertyImageController extends Controller
{
    /**
     * Enviar fotos
     *
     * Só o dono. `multipart/form-data` com `images[]` (JPEG, PNG ou WebP, até 2 MB cada, até 10 fotos por anúncio no total).
     * As fotos são recodificadas em JPEG (sem EXIF/GPS). Se o anúncio não tinha capa, a primeira enviada vira a capa.
     * Num anúncio reprovado, foto nova o devolve para análise. Erros vêm com `message` pronta para o usuário.
     */
    public function store(PropertyImagesRequest $request, Property $property, ImageStorage $storage, PropertyService $service): JsonResponse
    {
        $files = $request->file('images');
        $max = config('dommus.max_images_per_property');
        $existing = $property->images()->count();

        if ($existing + count($files) > $max) {
            throw ValidationException::withMessages(['images' => ["O anúncio pode ter no máximo {$max} fotos."]]);
        }

        $paths = array_map(fn ($file) => $storage->storePropertyImage($property->id, $file), $files);

        $created = DB::transaction(function () use ($property, $paths, $service) {
            $hasPrimary = $property->images()->where('is_primary', true)->exists();
            $nextOrder = (int) $property->images()->max('order') + ($property->images()->exists() ? 1 : 0);
            $created = [];

            foreach ($paths as $index => $path) {
                $created[] = $property->images()->create([
                    'path' => $path,
                    'is_primary' => ! $hasPrimary && $index === 0,
                    'order' => $nextOrder + $index,
                ]);
            }

            // Foto nova só reenvia para análise se o anúncio estava reprovado (6.3)
            if ($property->moderation_status === 'rejected') {
                $service->sendBackToReview($property);
                $property->save();
            } else {
                $property->touch();
            }

            return $created;
        });

        return response()->json(PropertyImageResource::collection($created), 201);
    }

    /**
     * Excluir foto
     *
     * Só o dono. Se era a capa, a próxima pela ordem vira capa. Não mexe na moderação.
     * Recusa (`422`) quando o anúncio ficaria com menos fotos que o mínimo (3): o dono adiciona outra antes.
     */
    public function destroy(Property $property, int $image): JsonResponse
    {
        Gate::authorize('update', $property);

        /** @var PropertyImage|null $photo */
        $photo = $property->images()->whereKey($image)->first();

        if ($photo === null) {
            throw new NotFoundHttpException('Foto não encontrada.');
        }

        $min = config('dommus.min_images_per_property');

        if ($property->images()->count() - 1 < $min) {
            throw ValidationException::withMessages(['image' => ["O anúncio precisa de pelo menos {$min} fotos. Adicione uma nova antes de excluir esta."]]);
        }

        DB::transaction(function () use ($property, $photo) {
            $photo->delete();

            // Era a capa: a próxima pela ordem assume (não mexe na moderação)
            if ($photo->is_primary) {
                $property->images()->reorder()->orderBy('order')->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });

        return response()->json(['message' => 'Foto excluída.']);
    }
}
