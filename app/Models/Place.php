<?php

namespace App\Models;

use App\Services\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** A named place added by Oppah staff; shown before public map results. */
class Place extends Model
{
    protected $guarded = ['id'];

    public const CATEGORIES = [
        'stand' => ['en' => 'Bus / taxi stand', 'sw' => 'Stendi'],
        'market' => ['en' => 'Market / shops', 'sw' => 'Soko / maduka'],
        'hospital' => ['en' => 'Hospital / clinic', 'sw' => 'Hospitali / zahanati'],
        'school' => ['en' => 'School / college', 'sw' => 'Shule / chuo'],
        'office' => ['en' => 'Office / bank', 'sw' => 'Ofisi / benki'],
        'hotel' => ['en' => 'Hotel / guest house', 'sw' => 'Hoteli / gesti'],
        'food' => ['en' => 'Restaurant / bar', 'sw' => 'Mgahawa / baa'],
        'worship' => ['en' => 'Church / mosque', 'sw' => 'Kanisa / msikiti'],
        'fuel' => ['en' => 'Fuel station', 'sw' => 'Kituo cha mafuta'],
        'area' => ['en' => 'Area / street', 'sw' => 'Mtaa / eneo'],
        'other' => ['en' => 'Other', 'sw' => 'Nyingine'],
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    public function zone(): BelongsTo { return $this->belongsTo(Zone::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function scopeActive(Builder $q): Builder { return $q->where('active', true); }

    /** About $meters around a point (box first, then the exact distance). */
    public static function near(float $lat, float $lng, int $meters): Collection
    {
        $d = $meters / 111000;
        $dLng = $d / max(0.2, cos(deg2rad($lat)));

        return static::active()
            ->whereBetween('lat', [$lat - $d, $lat + $d])
            ->whereBetween('lng', [$lng - $dLng, $lng + $dLng])
            ->get()
            ->map(fn (self $p) => tap($p, fn ($p) => $p->distance = Geo::distance($lat, $lng, $p->lat, $p->lng)))
            ->filter(fn (self $p) => $p->distance <= $meters)
            ->sortBy('distance')
            ->values();
    }

    /** Places whose name or other names contain the words typed; best matches and nearest first. */
    public static function search(string $query, ?float $lat = null, ?float $lng = null, int $limit = 5): Collection
    {
        $words = collect(preg_split('/\s+/', mb_strtolower(trim($query))))->filter(fn ($w) => mb_strlen($w) >= 2)->take(4);
        if ($words->isEmpty()) {
            return collect();
        }
        $q = static::active()->with('zone');
        foreach ($words as $w) {
            $like = '%'.addcslashes($w, '%_\\').'%';
            $q->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(aliases) LIKE ?', [$like]));
        }
        $first = $words->first();

        return $q->limit(50)->get()
            ->sortBy(fn (self $p) => [
                str_starts_with(mb_strtolower($p->name), $first) ? 0 : 1,
                $lat === null ? 0 : (int) Geo::distance($lat, $lng, $p->lat, $p->lng),
                -$p->uses,
            ])
            ->take($limit)->values();
    }

    /** The shape the apps already use for map results, marked as ours. */
    public function toResult(?string $locale = 'sw'): array
    {
        $kind = self::CATEGORIES[$this->category][$locale === 'en' ? 'en' : 'sw'] ?? null;

        return [
            'name' => $this->name,
            'address' => $this->description ?: collect([$kind, $this->zone?->name])->filter()->implode(' · '),
            'lat' => $this->lat,
            'lng' => $this->lng,
            'source' => 'oppah',
            'category' => $this->category,
            'place_id' => $this->id,
        ];
    }
}
