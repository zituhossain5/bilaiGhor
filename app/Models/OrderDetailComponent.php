<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDetailComponent extends Model
{
    protected $fillable = ['order_detail_id', 'product_id', 'product_name', 'quantity', 'unit_purchase_cost'];
}
