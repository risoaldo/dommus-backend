<?php

namespace App\Http\Controllers;

use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PropertyController extends Controller
{
    public function index(Request $request)
    {
        $query = Property::with(['user', 'images'])->where('status', 'available');

        if ($request->type) {
            $query->where('type', $request->type);
        }
        if ($request->transaction_type) {
            $query->where('transaction_type', $request->transaction_type);
        }
        if ($request->min_price) {
            $query->where('price', '>=', $request->min_price);
        }
        if ($request->max_price) {
            $query->where('price', '<=', $request->max_price);
        }
        if ($request->bedrooms) {
            $query->where('bedrooms', '>=', $request->bedrooms);
        }
        if ($request->neighborhood) {
            $query->where('neighborhood', 'ilike', "%{$request->neighborhood}%");
        }

        $properties = $query->orderBy('is_featured', 'desc')
                           ->orderBy('created_at', 'desc')
                           ->paginate(12);

        return response()->json($properties);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'type' => 'required|in:house,apartment,land,commercial,farm,inn,hotel',
            'transaction_type' => 'required|in:sale,rent,both',
            'price' => 'required|numeric|min:0',
            'rent_price' => 'nullable|numeric|min:0',
            'area' => 'required|numeric|min:0',
            'bedrooms' => 'integer|min:0',
            'bathrooms' => 'integer|min:0',
            'parking_spaces' => 'integer|min:0',
            'street' => 'required|string',
            'number' => 'nullable|string',
            'neighborhood' => 'required|string',
            'city' => 'string',
            'state' => 'string|size:2',
            'zip_code' => 'required|string|size:9',
            'features' => 'nullable|array',
            'accepts_financing' => 'boolean',
        ]);

        $validated['user_id'] = Auth::id();

        $property = Property::create($validated);

        return response()->json($property, 201);
    }

    public function show(Property $property)
    {
        $property->increment('views');
        $property->load(['user', 'images', 'financing']);

        return response()->json($property);
    }

    public function update(Request $request, Property $property)
    {
        if ($property->user_id !== Auth::id()) {
            return response()->json(['message' => 'Não autorizado'], 403);
        }

        $validated = $request->validate([
            'title' => 'string|max:255',
            'description' => 'string',
            'type' => 'in:house,apartment,land,commercial,farm,inn,hotel',
            'transaction_type' => 'in:sale,rent,both',
            'price' => 'numeric|min:0',
            'rent_price' => 'nullable|numeric|min:0',
            'area' => 'numeric|min:0',
            'bedrooms' => 'integer|min:0',
            'bathrooms' => 'integer|min:0',
            'parking_spaces' => 'integer|min:0',
            'street' => 'string',
            'number' => 'nullable|string',
            'neighborhood' => 'string',
            'features' => 'nullable|array',
            'status' => 'in:available,reserved,sold,rented',
            'accepts_financing' => 'boolean',
        ]);

        $property->update($validated);

        return response()->json($property);
    }

    public function destroy(Property $property)
    {
        if ($property->user_id !== Auth::id()) {
            return response()->json(['message' => 'Não autorizado'], 403);
        }

        $property->delete();

        return response()->json(['message' => 'Imóvel removido']);
    }

    public function myProperties()
    {
        $properties = Property::with('images')
            ->where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($properties);
    }
}
