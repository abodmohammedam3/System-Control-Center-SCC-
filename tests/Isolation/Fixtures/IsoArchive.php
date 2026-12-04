<?php

namespace Tests\Isolation\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Scc\Connector\Tenancy\BelongsToTenant;

/**
 * أرشيف البنود — هدف Job الواعي بالسياق في اختبارات العزل (M11).
 */
final class IsoArchive extends Model
{
    use BelongsToTenant;

    protected $table = 'iso_archives';

    protected $guarded = [];
}
