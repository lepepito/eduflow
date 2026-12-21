<?php

use App\Domain\Assessment\Services\Deadline;
use Carbon\CarbonImmutable;

$at = fn (string $time) => CarbonImmutable::parse("2027-01-20 {$time}");

it('ajoute la durée à l\'heure de début', function () use ($at) {
    expect(Deadline::compute($at('09:00'), 60, $at('12:00')))->toEqual($at('10:00'));
});

it('ne dépasse pas la fermeture de l\'épreuve', function () use ($at) {
    expect(Deadline::compute($at('11:30'), 60, $at('12:00')))->toEqual($at('12:00'));
});

it('donne un tiers temps à un candidat aménagé', function () use ($at) {
    expect(Deadline::compute($at('09:00'), 60, $at('12:00'), 33))->toEqual($at('10:19:48'));
});

it('repousse aussi la fermeture pour un candidat aménagé', function () use ($at) {
    expect(Deadline::compute($at('11:00'), 60, $at('12:00'), 50))->toEqual($at('12:30'));
});

it('n\'a pas d\'échéance sans durée ni fermeture', function () use ($at) {
    expect(Deadline::compute($at('09:00'), null, null))->toBeNull();
});
