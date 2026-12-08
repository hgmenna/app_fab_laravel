<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Traits\HasRoles;

/** Modelo de persistencia Club y sus relaciones de dominio. */
class Club extends Model
{
    use HasFactory, HasRoles;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'short_name',
        'logo_path',
        'website',
        'mail_contact',
        'contact_person',
        'notes',
        'phone',
        'address',
        'is_active',
        'tax_id',
        'bank_account_holder',
        'bank_tax_id',
        'bank_name',
        'bank_account_type',
        'bank_account_number',
        'bank_cbu',
        'bank_alias',
        'bank_treasury_email',
        'bank_transfer_instructions',
        'city_id',
        'location',
    ];

    /** Conversiones de tipos aplicadas a los atributos persistidos. */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Define la relación belongsTo con City del modelo Club.
     */
    public static function booted()
    {
        static::addGlobalScope('ordered', function (Builder $query) {
            $query->orderBy('name');
        });
    }

    /**
     * Define la relación belongsTo con City del modelo Club.
     */
    public function city()
    {
        return $this->belongsTo(City::class);
    }

    /**
     * Define la relación hasMany con Player del modelo Club.
     */
    public function players()
    {
        return $this->hasMany(Player::class);
    }

    // Pagos institucionales (el club puede pagar afiliaciones de jugadores)
    /**
     * Define la relación morphMany con Payment del modelo Club.
     */
    public function payments()
    {
        return $this->morphMany(Payment::class, 'payer');
    }

    /**
     * Define la relación hasMany con Tournament del modelo Club.
     */
    public function tournaments()
    {
        return $this->hasMany(Tournament::class, 'organizer_club_id');
    }

    /**
     * Comprueba si la entidad tiene los datos necesarios para recibir transferencias bancarias.
     */
    public function hasBankTransferData(): bool
    {
        return filled($this->bank_account_holder)
            && filled($this->bank_name)
            && (filled($this->bank_cbu) || filled($this->bank_alias));
    }

    /** Atributos calculados incluidos al serializar el modelo. */
    protected $appends = [
        'location',
    ];

    /**
     * ADD THE FOLLOWING METHODS TO YOUR Club MODEL
     *
     * The 'lat' and 'lng' attributes should exist as fields in your table schema,
     * holding standard decimal latitude and longitude coordinates.
     *
     * The 'location' attribute should NOT exist in your table schema, rather it is a computed attribute,
     * which you will use as the field name for your Filament Google Maps form fields and table columns.
     *
     * You may of course strip all comments, if you don't feel verbose.
     */

    /**
    * Returns the 'lat' and 'lng' attributes as the computed 'location' attribute,
    * as a standard Google Maps style Point array with 'lat' and 'lng' attributes.
    *
    * Used by the Filament Google Maps package.
    *
    * Requires the 'location' attribute be included in this model's $fillable array.
    *
    * @return array
    */

    public function getLocationAttribute(): array
    {
        return [
            "lat" => (float)$this->lat,
            "lng" => (float)$this->lng,
        ];
    }

    /**
    * Takes a Google style Point array of 'lat' and 'lng' values and assigns them to the
    * 'lat' and 'lng' attributes on this model.
    *
    * Used by the Filament Google Maps package.
    *
    * Requires the 'location' attribute be included in this model's $fillable array.
    *
    * @param ?array $location
    * @return void
    */
    public function setLocationAttribute(?array $location): void
    {
        if (is_array($location))
        {
            $this->attributes['lat'] = $location['lat'];
            $this->attributes['lng'] = $location['lng'];
            unset($this->attributes['location']);
        }
    }

    /**
     * Get the lat and lng attribute/field names used on this table
     *
     * Used by the Filament Google Maps package.
     *
     * @return string[]
     */
    public static function getLatLngAttributes(): array
    {
        return [
            'lat' => 'lat',
            'lng' => 'lng',
        ];
    }

   /**
    * Get the name of the computed location attribute
    *
    * Used by the Filament Google Maps package.
    *
    * @return string
    */
    public static function getComputedLocation(): string
    {
        return 'location';
    }
}
