<?php

use PHPUnit\Framework\TestCase;

final class DrinksTest extends TestCase
{
    private const PROFILE = ['weight_kg' => 80.0, 'sex' => 'm'];
    private const T0 = 1_760_000_000;

    private static function drink(int $minutes, int $ml = 500, float $abv = 5.0, array $extra = []): array
    {
        return $extra + [
            'ts' => self::T0 + $minutes * 60,
            'grams' => drinkGrams($ml, $abv),
            'volume_ml' => $ml,
            'abv' => $abv,
            'drink_id' => 1,
            'drink' => 'Bier',
            'round_by' => null,
        ];
    }

    public function testNoDrinksMeansSober(): void
    {
        $sim = simulateBac([], self::PROFILE, self::T0);
        $this->assertSame(0.0, $sim['current']);
        $this->assertNull($sim['peak']);
        $this->assertSame([], $sim['series']);
    }

    public function testOneBeerMatchesWidmarkEstimate(): void
    {
        // 0.5 l at 5 %: 19.7 g, minus 10 % resorption deficit, 80 kg * 0.68 => 0.33 ‰,
        // minus 0.15 ‰/h elimination during the 45 min of absorption => ~0.21 ‰
        $sim = simulateBac([self::drink(0)], self::PROFILE, self::T0 + 3600);
        $this->assertEqualsWithDelta(0.21, $sim['peak']['value'], 0.02);
        $this->assertGreaterThan(0.0, $sim['current']);
        $this->assertLessThan($sim['peak']['value'], $sim['current'], 'already past the peak after an hour');
        $this->assertNotNull($sim['sober_at']);
        $this->assertNull($sim['below_limit_at'], 'never above the limit');
    }

    public function testForecastForDrivingLimitAndSobriety(): void
    {
        $drinks = [self::drink(0), self::drink(20), self::drink(40), self::drink(60), self::drink(80)];
        $now = self::T0 + 100 * 60;
        $sim = simulateBac($drinks, self::PROFILE, $now);

        $this->assertGreaterThan(DRIVING_LIMIT, $sim['current']);
        $this->assertGreaterThan($now, $sim['below_limit_at']);
        $this->assertGreaterThan($sim['below_limit_at'], $sim['sober_at']);
        // elimination of 0.15 ‰/h: sober roughly peak / 0.15 hours after the peak
        $hoursAfterPeak = ($sim['sober_at'] - $sim['peak']['ts']) / 3600;
        $this->assertEqualsWithDelta($sim['peak']['value'] / ELIMINATION_PER_HOUR, $hoursAfterPeak, 0.2);
    }

    public function testWomenReachHigherValuesThanMen(): void
    {
        $drinks = [self::drink(0), self::drink(10)];
        $men = simulateBac($drinks, ['weight_kg' => 70.0, 'sex' => 'm'], self::T0 + 7200);
        $women = simulateBac($drinks, ['weight_kg' => 70.0, 'sex' => 'f'], self::T0 + 7200);
        $this->assertGreaterThan($men['peak']['value'], $women['peak']['value']);
    }

    public function testSessionStartsAfterBeingSoberAgain(): void
    {
        $drinks = [self::drink(0), self::drink(24 * 60)];
        $sim = simulateBac($drinks, self::PROFILE, self::T0 + 24 * 3600 + 600);
        $this->assertGreaterThanOrEqual(self::T0 + 23 * 3600, $sim['session_start']);
    }

    public function testBacAtInterpolatesAndIsZeroOutsideTheCurve(): void
    {
        $curve = bacCurve([self::drink(0)], self::PROFILE);
        $this->assertSame(0.0, bacAt($curve, self::T0 - 60));
        $this->assertSame(0.0, bacAt($curve, self::T0 + 48 * 3600));
        $mid = bacAt($curve, self::T0 + 30 * 60 + 60);
        $this->assertGreaterThan(min(bacAt($curve, self::T0 + 1800), bacAt($curve, self::T0 + 1920)) - 0.0001, $mid);
        $this->assertLessThan(max(bacAt($curve, self::T0 + 1800), bacAt($curve, self::T0 + 1920)) + 0.0001, $mid);
    }

    public function testCurveStopsOnceSoberNoMatterHowLongAgoTheEventWas(): void
    {
        $curve = bacCurve([self::drink(0), self::drink(30)], self::PROFILE);
        $this->assertSame(0.0, end($curve)[1]);
        // two beers are gone within a few hours: far fewer points than steps up to "now"
        $this->assertLessThan(200, count($curve));

        $weeksLater = self::T0 + 30 * 24 * 3600;
        $sim = simulateBac([self::drink(0), self::drink(30)], self::PROFILE, $weeksLater);
        $this->assertSame(0.0, $sim['current']);
        $this->assertLessThan(200, count($sim['series']));
    }

    public function testSoberPhasesBetweenDrinksAreSkipped(): void
    {
        $twoWeeks = 14 * 24 * 60;
        $curve = bacCurve([self::drink(0), self::drink($twoWeeks)], self::PROFILE);
        $this->assertLessThan(200, count($curve));
        $this->assertSame(0.0, bacAt($curve, self::T0 + 7 * 24 * 3600));
        $this->assertGreaterThan(0.0, bacAt($curve, self::T0 + ($twoWeeks + 45) * 60));
    }

    public function testCurveEndsEvenForAbsurdAmounts(): void
    {
        $curve = bacCurve([self::drink(0, 3000, 96.0)], self::PROFILE);
        $this->assertLessThanOrEqual(BAC_MAX_HOURS_AFTER_LAST_DRINK * 30 + 2, count($curve));
    }

    public function testStats(): void
    {
        $drinks = [
            self::drink(0),
            self::drink(30, 20, 40.0, ['drink' => 'Shot', 'drink_id' => 2]),
            self::drink(60, 500, 5.0, ['round_by' => 'dev_other']),
        ];
        $stats = drinkStats($drinks, 'dev_me');
        $this->assertSame(3, $stats['count']);
        $this->assertSame(['name' => 'Bier', 'count' => 2], $stats['favorite']);
        $this->assertSame(60, $stats['duration_min']);
        $this->assertSame(3.0, $stats['per_hour']);
        $this->assertSame(1, $stats['received_rounds']);
        $this->assertEqualsWithDelta(1.02, $stats['volume_l'], 0.001);
    }

    public function testBadges(): void
    {
        $drinks = [
            self::drink(0, 20, 40.0, ['drink_id' => 1]),
            self::drink(10, 20, 40.0, ['drink_id' => 2]),
            self::drink(20, 20, 40.0, ['drink_id' => 3]),
            self::drink(400, 1000, 5.5, ['drink_id' => 4]),
        ];
        $sim = simulateBac($drinks, self::PROFILE, self::T0 + 500 * 60);
        $badges = array_column(drinkBadges($drinks, $sim, ['photos' => 5, 'rounds' => 0, 'team' => true, 'rank' => 2]), 'earned', 'key');

        $this->assertTrue($badges['first']);
        $this->assertTrue($badges['shots']);
        $this->assertTrue($badges['sprint']);
        $this->assertTrue($badges['variety']);
        $this->assertTrue($badges['mass']);
        $this->assertTrue($badges['marathon']);
        $this->assertTrue($badges['paparazzo']);
        $this->assertTrue($badges['team']);
        $this->assertFalse($badges['round']);
        $this->assertFalse($badges['top']);
        $this->assertFalse($badges['ten']);
    }

    public function testGuestRefIsStableAndDoesNotRevealTheDevice(): void
    {
        $ref = drinkGuestRef('event-a', 'dev_secret');
        $this->assertSame($ref, drinkGuestRef('event-a', 'dev_secret'));
        $this->assertNotSame($ref, drinkGuestRef('event-b', 'dev_secret'));
        $this->assertStringNotContainsString('secret', $ref);
        $this->assertSame(16, strlen($ref));
    }

    private static function checkin(string $name, ?string $device, int $minutes, int $ml = 500, float $abv = 5.0): array
    {
        return self::drink($minutes, $ml, $abv, ['name' => $name, 'device' => $device, 'img' => null]);
    }

    private static function profile(string $name, float $kg, string $sex, ?string $team = null, bool $bodySet = true): array
    {
        return ['name' => $name, 'weight_kg' => $kg, 'sex' => $sex, 'team_id' => null, 'team' => $team,
            'is_default' => false, 'body_set' => $bodySet];
    }

    public function testSameNameOnTwoDevicesIsOnePerson(): void
    {
        // "LB" checked in on two phones; "lb " is the same name
        $checkins = [
            self::checkin('LB', 'dev_a', 0),
            self::checkin('LB', 'dev_b', 30),
            self::checkin('lb ', 'dev_a', 60),
            self::checkin('Anna', 'dev_c', 0),
        ];
        $profiles = ['dev_a' => self::profile('LB', 73, 'm', 'Weizen'), 'dev_b' => self::profile('LB', 75, 'm', 'Weizen', false)];
        $people = drinkRank($checkins, $profiles, true, self::T0 + 7200)['people'];

        $this->assertCount(2, $people);
        $this->assertSame('LB', $people[0]['name']);
        $this->assertSame(3, $people[0]['drinks']);
        $this->assertSame(['dev_a', 'dev_b'], $people[0]['devices']);
        $this->assertTrue($people[0]['body_set']);
    }

    public function testRenamedDeviceIsOnePersonOnlyWhenMergingByDevice(): void
    {
        $checkins = [self::checkin('Marco', 'dev_m', 0), self::checkin('Marco der Zerstörer', 'dev_m', 60)];
        $profiles = ['dev_m' => self::profile('Marco der Zerstörer', 75, 'm')];

        $merged = drinkRank($checkins, $profiles, true, self::T0)['people'];
        $this->assertCount(1, $merged);
        $this->assertSame('Marco der Zerstörer', $merged[0]['name']);

        $this->assertCount(2, drinkRank($checkins, $profiles, false, self::T0)['people']);
    }

    public function testOldNameOfARenamedDeviceIsFreeForSomeoneElse(): void
    {
        // dev_l checked in as "Lukas", then renamed itself; later another guest calls themselves "Lukas"
        $checkins = [self::checkin('Lukas', 'dev_l', 0), self::checkin('Lukas', 'dev_l', 30), self::checkin('Lukas', 'dev_other', 60)];
        $profiles = ['dev_l' => self::profile('Luki', 80, 'm'), 'dev_other' => self::profile('Lukas', 70, 'm')];
        $people = drinkRank($checkins, $profiles, true, self::T0 + 7200)['people'];

        $this->assertCount(2, $people);
        $this->assertSame(['Luki', 2, ['dev_l']], [$people[0]['name'], $people[0]['drinks'], $people[0]['devices']]);
        $this->assertSame(['Lukas', 1, ['dev_other']], [$people[1]['name'], $people[1]['drinks'], $people[1]['devices']]);
    }

    public function testLinkCodesAreTypedFreely(): void
    {
        $this->assertSame('ABCD2345', drinkNormalizeLinkCode(' abcd-2345 '));
        $this->assertSame('', drinkNormalizeLinkCode('–'));
        $this->assertSame(32, strlen(DEVICE_LINK_ALPHABET), 'a power of two keeps random_int() picks uniform');
        $this->assertStringNotContainsString('0', DEVICE_LINK_ALPHABET);
        $this->assertStringNotContainsString('O', DEVICE_LINK_ALPHABET);
    }

    public function testDrinkIconFollowsGlassType(): void
    {
        require_once __DIR__ . '/../src/lib/guest_nav.php';
        $this->assertSame('glass', drinkIconName(500, 5.4));
        $this->assertSame('flute', drinkIconName(100, 11.0));
        $this->assertSame('flute', drinkIconName(250, 8.0));
        $this->assertSame('shot', drinkIconName(20, 38.0));
        $this->assertSame('glass', drinkIconName(null, null));
    }

    public function testWeightFromAnyDeviceOfThePersonIsUsed(): void
    {
        $checkins = [self::checkin('Tina', 'dev_1', 0), self::checkin('Tina', 'dev_1', 10), self::checkin('Tina', 'dev_2', 20)];
        // the device with most check-ins has no weight, the other one does
        $profiles = ['dev_1' => self::profile('Tina', 75, 'm', 'Rot', false), 'dev_2' => self::profile('Tina', 55, 'f')];
        $person = drinkRank($checkins, $profiles, true, self::T0 + 3600)['people'][0];

        $expected = simulateBac($checkins, ['weight_kg' => 55.0, 'sex' => 'f'], self::T0 + 3600, false);
        $this->assertSame($expected['peak']['value'], $person['peak']);
        $this->assertSame('Rot', $person['team']);
    }

    public function testRankingByAlcoholOrPeakAndTeamsByAverage(): void
    {
        $checkins = [
            // heavy guy, lots of beer: most alcohol, low BAC
            self::checkin('Big', 'dev_big', 0),
            self::checkin('Big', 'dev_big', 20),
            self::checkin('Big', 'dev_big', 40),
            // light guest, less alcohol: higher BAC
            self::checkin('Small', 'dev_small', 0, 250, 12.0),
            self::checkin('Small', 'dev_small', 20, 250, 12.0),
            self::checkin('Solo', 'dev_solo', 0, 330, 5.0),
        ];
        $profiles = [
            'dev_big' => self::profile('Big', 120, 'm', 'Many'),
            'dev_small' => self::profile('Small', 50, 'f', 'Many'),
            'dev_solo' => self::profile('Solo', 80, 'm', 'One'),
        ];
        $now = self::T0 + 7200;

        $byGrams = drinkRank($checkins, $profiles, true, $now, 'grams');
        $this->assertSame(['Big', 'Small', 'Solo'], array_column($byGrams['people'], 'name'));
        $this->assertSame(round(3 * drinkGrams(500, 5.0), 1), $byGrams['people'][0]['grams']);
        $this->assertSame(['Many', 'One'], array_column($byGrams['teams'], 'name'));
        $this->assertSame(round((3 * drinkGrams(500, 5.0) + 2 * drinkGrams(250, 12.0)) / 2, 1), $byGrams['teams'][0]['avg_grams']);

        $byPeak = drinkRank($checkins, $profiles, true, $now, 'peak');
        $this->assertSame('Small', $byPeak['people'][0]['name']);
        $this->assertGreaterThan($byPeak['people'][1]['peak'], $byPeak['people'][0]['peak']);
    }

    public function testTeamsAreRankedByAverageNotSize(): void
    {
        $checkins = [
            self::checkin('A1', 'a1', 0), self::checkin('A2', 'a2', 0), self::checkin('A3', 'a3', 0),
            self::checkin('B1', 'b1', 0), self::checkin('B1', 'b1', 10),
        ];
        $profiles = [
            'a1' => self::profile('A1', 80, 'm', 'Big team'), 'a2' => self::profile('A2', 80, 'm', 'Big team'),
            'a3' => self::profile('A3', 80, 'm', 'Big team'), 'b1' => self::profile('B1', 80, 'm', 'Small team'),
        ];
        $teams = drinkRank($checkins, $profiles, true, self::T0)['teams'];
        $this->assertSame(['Small team', 'Big team'], array_column($teams, 'name'));
    }

    public function testRoundCandidatesWithoutMyselfAndWithoutDuplicates(): void
    {
        $guests = [
            'r1' => ['device' => 'dev_me', 'name' => 'Lukas', 'ts' => 10],
            'r2' => ['device' => 'dev_old', 'name' => 'lukas', 'ts' => 5],   // me on another device
            'r3' => ['device' => 'dev_p1', 'name' => 'Peter', 'ts' => 1],
            'r4' => ['device' => 'dev_p2', 'name' => 'Peter', 'ts' => 9],
            'r5' => ['device' => 'dev_a', 'name' => 'Anna', 'ts' => 3],
        ];
        $this->assertSame(
            [['ref' => 'r5', 'name' => 'Anna'], ['ref' => 'r4', 'name' => 'Peter']],
            drinkRoundCandidates($guests, 'dev_me', 'Lukas')
        );
    }

    public function testResolveTimeKeepsTheNightTogether(): void
    {
        $tz = new DateTimeZone(APP_TIMEZONE);
        $at = static fn (string $local): int => (new DateTimeImmutable($local, $tz))->getTimestamp();
        $now = $at('2027-01-01 03:00');

        // 23:50 on New Year's Eve moved to 00:30 is the next day, not the same morning
        $this->assertSame($at('2027-01-01 00:30'), drinkResolveTime($at('2026-12-31 23:50'), '00:30', $now));
        // 00:10 moved back to 23:40 is the evening before
        $this->assertSame($at('2026-12-31 23:40'), drinkResolveTime($at('2027-01-01 00:10'), '23:40', $now));
        $this->assertSame($at('2026-12-31 21:15'), drinkResolveTime($at('2026-12-31 21:00'), '21:15', $now));
        $this->assertNull(drinkResolveTime($at('2027-01-01 02:00'), '04:00', $now), 'no times in the future');
        $this->assertNull(drinkResolveTime($at('2027-01-01 02:00'), '25:00', $now));
    }
}
