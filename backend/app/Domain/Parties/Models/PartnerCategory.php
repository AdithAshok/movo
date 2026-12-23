<?php

namespace App\Domain\Parties\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\PartnerCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A kind of partner: hotel, homestay, houseboat, fuel station... Each business keeps its own list, starting
 * from DEFAULTS, and adds its own. Its group decides the icon and where it shows (stays near a night halt).
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $key
 * @property string $name
 * @property string $group
 * @property Carbon|null $archived_at
 */
#[UseFactory(PartnerCategoryFactory::class)]
class PartnerCategory extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<PartnerCategoryFactory> */
    use HasFactory;

    public const GROUPS = ['stay' => 'Stays', 'food' => 'Food', 'activity' => 'Things to do', 'vehicle' => 'For the vehicle'];

    public const ICONS = ['stay' => 'bed-double', 'food' => 'utensils', 'activity' => 'mountain', 'vehicle' => 'wrench'];

    /** Kerala Tourism's classes (homestay, serviced villa, houseboat, Ayurveda centre) plus the usual booking-site types. */
    public const DEFAULTS = [
        'hotel' => ['Hotel', 'stay'], 'resort' => ['Resort', 'stay'], 'homestay' => ['Homestay', 'stay'],
        'villa' => ['Serviced villa', 'stay'], 'apartment' => ['Apartment / flat', 'stay'], 'houseboat' => ['Houseboat', 'stay'],
        'cottage' => ['Cottage / cabin', 'stay'], 'tree-house' => ['Tree house', 'stay'], 'guest-house' => ['Guest house / lodge', 'stay'],
        'hostel' => ['Hostel / dormitory', 'stay'], 'camp' => ['Tent / camp', 'stay'], 'farm-stay' => ['Farm or plantation stay', 'stay'],
        'restaurant' => ['Restaurant', 'food'], 'cafe' => ['Café / bakery', 'food'], 'meal-stop' => ['Highway meal stop', 'food'], 'caterer' => ['Caterer', 'food'],
        'ayurveda' => ['Ayurveda centre / spa', 'activity'], 'guide' => ['Tour guide', 'activity'], 'adventure' => ['Adventure / activity', 'activity'],
        'boating' => ['Boating / kayaking', 'activity'], 'attraction' => ['Park / attraction', 'activity'], 'shop' => ['Shop (spices, handicrafts)', 'activity'],
        'fuel' => ['Fuel station', 'vehicle'], 'workshop' => ['Mechanic / workshop', 'vehicle'], 'tyres' => ['Tyre shop', 'vehicle'],
        'wash' => ['Car wash', 'vehicle'], 'towing' => ['Towing / breakdown', 'vehicle'],
    ];

    protected $fillable = ['key', 'name', 'group'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /**
     * The current organisation's categories, archived ones included; DEFAULTS are added the first time.
     *
     * @return Collection<int, static> */
    public static function listed(): Collection
    {
        if (! static::query()->exists()) {
            foreach (self::DEFAULTS as $key => [$name, $group]) {
                static::create(['key' => $key, 'name' => $name, 'group' => $group]);
            }
        }

        return static::query()->orderByRaw("FIELD(`group`, 'stay', 'food', 'activity', 'vehicle')")->orderBy('name')->get();
    }

    public function icon(): string
    {
        return self::ICONS[$this->group] ?? 'map-pin';
    }
}
