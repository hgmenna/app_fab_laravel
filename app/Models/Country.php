<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/** Modelo de persistencia Country y sus relaciones de dominio. */
class Country extends Model
{
    use HasFactory;

    /** Atributos admitidos para asignación masiva del modelo. */
    protected $fillable = [
        'name',
        'iso_3166_2',
        'iso_3166_3',
        'iso_3166_numeric',
        'phone_code',
        'capital',
        'currency_name',
        'currency_code',
        'currency_symbol',
        'tld',
        'native',
        'region',
        'subregion',
        'timezones',
        'translations',
        'latitude',
        'longitude',
        'emoji',
        'emojiU'
    ];


}
