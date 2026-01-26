<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\PropertyImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class PropertyImageController extends Controller
{
    public function store(Request $request, Property $property)
    {
        if ($property->user_id !== Auth::id()) {
            return response()->json(['message' => 'Não autorizado'], 403);
        }

        $request->validate([
            'images' => 'required|array|min:1|max:10',
            'images.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $uploadedImages = [];

        foreach ($request->file('images') as $index => $image) {
            $path = $image->store('properties/' . $property->id, 'public');

            $propertyImage = PropertyImage::create([
                'property_id' => $property->id,
                'url' => '/storage/' . $path,
                'is_primary' => $index === 0 && $property->images()->count() === 0,
                'order' => $property->images()->count() + $index,
            ]);

            $uploadedImages[] = $propertyImage;
        }

        return response()->json($uploadedImages, 201);
    }
}
