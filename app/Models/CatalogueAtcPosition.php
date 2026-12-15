<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A known position in the ATC Position Catalogue, which Users who can manage Staffing pick from
 * when adding ATC Positions to an Event. An Integration fills it and owns its entries, so they're
 * read-only in the Hub. Event Positions copy what they need, so changes here never alter them.
 */
class CatalogueAtcPosition extends Model
{
    protected $table = 'catalogue_positions';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['callsign', 'name', 'frequency', 'integration'];
}
