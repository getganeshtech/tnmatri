<?php

namespace App\Modules\Matchmaking;

use App\Modules\Profile\Profile;

class Porutham
{
    // Traditional tables from The Great South Indian Panchangam, pp. 25–33.
    // Stars are indexed from Ashwini. Signs are indexed from Mesham.
    private const GANA_GROUPS = [
        'deva' => [0, 4, 6, 7, 12, 14, 16, 21, 26],
        'manushya' => [1, 3, 5, 10, 11, 19, 20, 24, 25],
    ];

    private const YONI = [0, 1, 2, 3, 3, 4, 5, 2, 5, 6, 6, 7, 8, 9, 8, 9, 10, 10, 4, 11, 12, 11, 13, 0, 13, 7, 1];

    // The table order is horse, elephant, sheep, serpent, dog, cat, rat, cow,
    // buffalo, tiger, hare, monkey, mongoose, lion.
    private const YONI_UNITS = [
        '42232221013321', '24332222312320', '23421213312031', '33242111122202',
        '22124212210211', '22212402213321', '22111042222212', '12312224303221',
        '03312223412221', '11121120141121', '12220323214221', '33022322212432',
        '22301212222342', '10121121211224',
    ];

    private const RAJJU = [0, 1, 2, 3, 4, 3, 2, 1, 0, 0, 1, 2, 3, 4, 3, 2, 1, 0, 0, 1, 2, 3, 4, 3, 2, 1, 0];
    private const VEDHA = [17, 16, 15, 14, 22, 21, 20, 19, 18, 26, 25, 24, 23, null, 3, 2, 1, 0, 8, 7, 6, 5, 4, 12, 11, 10, 9];
    private const SIGN_LORD = ['mars', 'venus', 'mercury', 'moon', 'sun', 'mercury', 'venus', 'mars', 'jupiter', 'saturn', 'saturn', 'jupiter'];
    private const FRIENDS = [
        'sun' => ['jupiter', 'mercury', 'moon'], 'moon' => ['venus', 'saturn', 'sun', 'mercury'],
        'mars' => ['sun', 'moon', 'jupiter'], 'mercury' => ['sun', 'venus'],
        'jupiter' => ['sun', 'moon', 'mars'], 'venus' => ['mercury', 'saturn'], 'saturn' => ['mercury', 'venus'],
    ];
    private const NEUTRAL = [
        'sun' => ['mars'], 'moon' => ['mars', 'jupiter'], 'mars' => ['venus', 'saturn'],
        'mercury' => ['mars', 'jupiter'], 'jupiter' => ['saturn'], 'venus' => ['mars', 'jupiter'], 'saturn' => ['jupiter'],
    ];
    private const VASYA = [[4, 7], [3, 6], [5], [7, 8], [6], [11, 2], [9, 5], [3], [11], [0, 10], [0], [9]];

    public function chart(Profile $profile): ?array
    {
        $birth = $profile->answers[5] ?? [];
        if (! ($birth['porutham_enabled'] ?? false) || ! in_array($profile->gender, ['man', 'woman'], true)) {
            return null;
        }

        $star = filter_var($birth['nakshatra'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 26]]);
        $pada = filter_var($birth['nakshatra_pada'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4]]);

        return $star === false || $pada === false ? null : ['star' => $star, 'sign' => intdiv($star * 4 + $pada - 1, 9)];
    }

    public function compare(array $bride, array $groom): array
    {
        $a = $bride['star'];
        $b = $groom['star'];
        $left = $bride['sign'];
        $right = $groom['sign'];
        $distance = ($b - $a + 27) % 27 + 1;
        $signDistance = ($right - $left + 12) % 12 + 1;
        $friendship = self::friendship(self::SIGN_LORD[$left], self::SIGN_LORD[$right]);
        $yoni = (int) self::YONI_UNITS[self::YONI[$a]][self::YONI[$b]];
        $brideGana = self::gana($a);
        $groomGana = self::gana($b);
        $checks = [
            'Dina' => in_array($distance % 9, [0, 2, 4, 6, 8], true) ? 'match' : 'no_match',
            'Gana' => $brideGana === $groomGana ? 'match' : ($brideGana === 'rakshasa' ? 'no_match' : 'partial'),
            'Mahendra' => $distance > 1 && $distance % 3 === 1 ? 'match' : 'no_match',
            'Stree Deergha' => $distance > 9 ? 'match' : ($distance > 7 || ($signDistance >= 7 && $friendship === 'match') ? 'partial' : 'no_match'),
            'Yoni' => $yoni >= 3 ? 'match' : ($yoni > 0 ? 'partial' : 'no_match'),
            'Rasi' => $signDistance >= 7 || $friendship === 'match' ? 'match' : ($signDistance === 1 ? 'partial' : 'no_match'),
            'Rasi Adhipathi' => $friendship,
            'Vasya' => in_array($right, self::VASYA[$left], true) ? 'match' : (in_array($left, self::VASYA[$right], true) ? 'partial' : 'no_match'),
            'Rajju' => self::RAJJU[$a] !== self::RAJJU[$b] ? 'match' : 'no_match',
            'Vedha' => self::VEDHA[$a] !== $b ? 'match' : 'no_match',
        ];

        return [
            'matched' => count(array_filter($checks, fn (string $result) => $result === 'match')),
            'partial' => count(array_filter($checks, fn (string $result) => $result === 'partial')),
            'checks' => $checks,
        ];
    }

    private static function gana(int $star): string
    {
        return match (true) {
            in_array($star, self::GANA_GROUPS['deva'], true) => 'deva',
            in_array($star, self::GANA_GROUPS['manushya'], true) => 'manushya',
            default => 'rakshasa',
        };
    }

    private static function friendship(string $left, string $right): string
    {
        $forward = in_array($right, self::FRIENDS[$left], true);
        $reverse = in_array($left, self::FRIENDS[$right], true);
        if ($left === $right || ($forward && $reverse)) {
            return 'match';
        }

        return ($forward || in_array($right, self::NEUTRAL[$left], true))
            && ($reverse || in_array($left, self::NEUTRAL[$right], true)) ? 'partial' : 'no_match';
    }
}
