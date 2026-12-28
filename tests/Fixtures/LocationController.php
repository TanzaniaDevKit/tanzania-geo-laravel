<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests\Fixtures;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use TanzaniaDevKit\LaravelGeo\Facades\Geo;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\LaravelGeo\Rules\LocationId;

/**
 * The kind of controller the README describes: dependent dropdowns,
 * autocomplete, and a form that stores an address.
 */
final class LocationController
{
    public function __construct(private readonly GeoService $geo) {}

    public function regions(): JsonResponse
    {
        return response()->json($this->geo->regions());
    }

    public function districts(string $region): JsonResponse
    {
        return response()->json(Geo::districtsByRegion($region));
    }

    public function wards(GeoService $geo, string $district): JsonResponse
    {
        return response()->json(array_map(
            static fn($ward): array => ['id' => $ward->id, 'name' => $ward->name],
            $geo->wardsByDistrict($district),
        ));
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:50']]);
        $query = is_string($validated['q'] ?? null) ? $validated['q'] : '';

        return response()->json(Geo::searchLocations($query, limit: 8, fuzzy: true));
    }

    public function store(Request $request): JsonResponse
    {
        $address = $request->validate([
            'region_id' => ['required', LocationId::region()],
            'district_id' => ['required', LocationId::district()->withinField('region_id')],
            'ward_id' => ['required', LocationId::ward()->withinField('district_id')],
        ]);

        return response()->json($address, 201);
    }
}
