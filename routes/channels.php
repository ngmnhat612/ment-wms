<?php

use App\Models\Master\Account;
use Illuminate\Support\Facades\Broadcast;

// Kênh thông báo riêng của từng tài khoản: chỉ chủ tài khoản được nghe.
Broadcast::channel('App.Models.Master.Account.{id}', function (Account $account, $id) {
    return (int) $account->id === (int) $id;
});
