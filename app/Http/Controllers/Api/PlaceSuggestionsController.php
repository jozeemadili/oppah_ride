<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Riders and drivers suggest a place where they stand; staff check it before it shows to everyone. */
class PlaceSuggestionsController extends Controller
{
    public const PER_DAY = 10;

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Place::CATEGORIES))],
            'note' => ['nullable', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-12,-0.9'],
            'lng' => ['required', 'numeric', 'between:29,41'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0'],
        ], [
            'lat.between' => 'Oppah Ride works in Tanzania only. / Oppah Ride inafanya kazi Tanzania pekee.',
            'lng.between' => 'Oppah Ride works in Tanzania only. / Oppah Ride inafanya kazi Tanzania pekee.',
        ]);
        $user = $request->user();
        if (PlaceSuggestion::where('user_id', $user->id)->where('created_at', '>', now()->subDay())->count() >= self::PER_DAY) {
            throw ValidationException::withMessages(['name' => 'You have sent many places today. Thank you! Try again tomorrow. / Umetuma maeneo mengi leo. Asante! Jaribu tena kesho.']);
        }
        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];
        $suggestion = PlaceSuggestion::create([
            'user_id' => $user->id,
            'app' => $user->tokenCan('driver') ? 'driver' : 'rider',
            'name' => trim($data['name']),
            'category' => $data['category'],
            'note' => $data['note'] ?? null,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy_m' => isset($data['accuracy_m']) ? min(65000, (int) round($data['accuracy_m'])) : null,
            'zone_id' => Zone::at($lat, $lng)?->id,
            'status' => 'pending',
        ]);

        return [
            'ok' => true,
            'message' => 'Thank you! We will check it and add it soon. / Asante! Tutalikagua na kuliongeza hivi karibuni.',
            'data' => self::present($suggestion),
        ];
    }

    public function mine(Request $request)
    {
        return ['data' => PlaceSuggestion::where('user_id', $request->user()->id)->latest('id')->limit(30)->get()->map(fn ($s) => self::present($s))];
    }

    public static function present(PlaceSuggestion $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'category' => $s->category, 'status' => $s->status,
            'review_note' => $s->review_note, 'lat' => $s->lat, 'lng' => $s->lng,
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }
}
