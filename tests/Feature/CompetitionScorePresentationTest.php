<?php

use Illuminate\Support\Facades\Blade;

it('distinguishes pending live and confirmed winning scores with the shared component', function () {
    expect(Blade::render('<x-competition.score />'))->toContain('competition-score')->toContain('—')->not->toContain('is-set-winner');
    expect(Blade::render('<x-competition.score :points="100" :target="100" live />'))->toContain('is-live')->not->toContain('is-set-winner');
    expect(Blade::render('<x-competition.score :points="100" :target="100" confirmed />'))->toContain('is-set-winner')->not->toContain('is-live');
    expect(Blade::render('<x-competition.score :points="68" :target="100" confirmed />'))->not->toContain('is-set-winner');
    expect(Blade::render('<x-competition.score :points="4" :winner="true" />'))->toContain('is-set-winner');
});
