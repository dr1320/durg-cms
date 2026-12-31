<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DURG-CMS 3.3: a unit of an update campaign, its ring and its last push */
class UpdateCampaignUnit extends Model
{
    public $timestamps = false;

    protected $fillable = ['update_campaign_id', 'firewall_id', 'ring', 'update_pack_push_id'];

    /** @return BelongsTo<UpdateCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UpdateCampaign::class, 'update_campaign_id');
    }

    /** @return BelongsTo<Firewall, $this> */
    public function firewall(): BelongsTo
    {
        return $this->belongsTo(Firewall::class);
    }

    /** @return BelongsTo<UpdatePackPush, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(UpdatePackPush::class, 'update_pack_push_id');
    }
}
