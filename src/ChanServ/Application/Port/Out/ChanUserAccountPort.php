<?php

declare(strict_types=1);

namespace App\ChanServ\Application\Port\Out;

use App\ChanServ\Application\Model\ChanAccountView;

interface ChanUserAccountPort
{
    public function findAccountByNick(string $nickname): ?ChanAccountView;

    /**
     * @param list<string> $nicknames
     *
     * @return array<string, ChanAccountView> keyed by each queried nickname whose registration is equivalent under the negotiated casemapping
     */
    public function findAccountsByNicks(array $nicknames): array;

    public function findAccountById(int $id): ?ChanAccountView;

    public function findIdByNick(string $nickname): ?int;

    public function findNicknameById(int $id): ?string;

    /** @param list<int> $ids
     *
     * @return array<int, string> found nicknames keyed by nickname ID
     */
    public function findNicknamesByIds(array $ids): array;
}
