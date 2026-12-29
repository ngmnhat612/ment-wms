<?php

use App\Models\Master\Account;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.Master.Account.{id}', function (Account $account, $id) {
    return (int) $account->id === (int) $id;
});
