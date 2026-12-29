<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Account;

interface AccountRepositoryInterface
{
    public function create(array $data): Account;

    public function update(Account $account, array $data): bool;

    public function delete(Account $account): bool;

    public function usernameExists(string $username): bool;
}
