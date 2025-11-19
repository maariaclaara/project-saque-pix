<?php
namespace App\Model;

use Hyperf\DbConnection\Model\Model;

class AccountWithdrawPix extends Model
{
    protected $table = 'account_withdraw_pix';
    protected $fillable = ['account_withdraw_id', 'type', 'key'];
    public $timestamps = false;
}
