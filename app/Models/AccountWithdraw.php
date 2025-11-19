<?php
namespace App\Model;

use Hyperf\DbConnection\Model\Model;

class AccountWithdraw extends Model
{
    protected $table = 'account_withdraw';
    protected $fillable = [
        'id', 'account_id', 'method', 'amount', 'scheduled',
        'scheduled_for', 'done', 'error', 'error_reason'
    ];
    public $timestamps = true;

    public function account() { return $this->belongsTo(Account::class, 'account_id'); }
    public function pix() { return $this->hasOne(AccountWithdrawPix::class, 'account_withdraw_id'); }
}
