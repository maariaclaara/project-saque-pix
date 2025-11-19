<?php
namespace App\Model;

use Hyperf\DbConnection\Model\Model;

class Account extends Model
{
    protected $table = 'account';
    protected $fillable = ['id', 'name', 'balance'];
    public $timestamps = true;
}
