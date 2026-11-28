<?php

declare(strict_types=1);

namespace MoralCart\Spec;

/**
 * Reference for the counts served beside a list: followers and co-signers, each split by
 * how the account is verified.
 *
 * Only stored follows can be counted. A silent follow lives in the buyer's own file and
 * reaches no host, so it is in no count. A follow in "watch" mode is not a follower.
 * A follower figure below 5 is shown as "fewer than 5", and that holds for each figure.
 */
final class Counts
{
    public const LEVELS = ['email', 'paid', 'verified_org'];
    public const SMALL = 'fewer than 5';

    /**
     * @param array{accounts: list<array{id: int, type: string, level: string}>,
     *     follows: list<array{account: int, target: string, mode: string, visibility: string}>,
     *     cosigns: list<array{account: int, list: string}>} $stored
     */
    public function __construct(private array $stored, private Library $library)
    {
    }

    /**
     * Followers of a list, as shown: a number, or "fewer than 5".
     *
     * @return array<string, int|string> level => figure
     */
    public function followers(string $listUrl): array
    {
        $accounts = [];
        foreach ($this->stored['follows'] as $follow) {
            if ($follow['mode'] === 'watch') {
                continue;
            }
            // A follow of a profile stands for a follow of each of its lists.
            $covers = str_starts_with($follow['target'], '@')
                ? in_array($listUrl, $this->library->listsOf(substr($follow['target'], 1)), true)
                : $follow['target'] === $listUrl;
            if ($covers) {
                $accounts[$follow['account']] = true; // one account is one follower, by whatever route
            }
        }
        return array_map(
            static fn(int $count): int|string => $count < 5 ? self::SMALL : $count,
            $this->byLevel(array_keys($accounts))
        );
    }

    /**
     * Co-signers of a list. A co-sign is public and shown by name, so these are plain numbers.
     *
     * @return array<string, int> level => count
     */
    public function cosigners(string $listUrl): array
    {
        $accounts = [];
        foreach ($this->stored['cosigns'] as $cosign) {
            if ($cosign['list'] === $listUrl) {
                $accounts[$cosign['account']] = true;
            }
        }
        return $this->byLevel(array_keys($accounts));
    }

    /**
     * @param list<int> $accounts
     * @return array<string, int>
     */
    private function byLevel(array $accounts): array
    {
        $levels = array_column($this->stored['accounts'], 'level', 'id');
        $counts = array_fill_keys(self::LEVELS, 0);
        foreach ($accounts as $account) {
            $counts[$levels[$account]]++;
        }
        return $counts;
    }
}
