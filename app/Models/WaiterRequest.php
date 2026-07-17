<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaiterRequest extends Model
{
    protected $fillable = ['business_id', 'table_session_id', 'service_point_id', 'order_id', 'request_type', 'status', 'note'];
}
