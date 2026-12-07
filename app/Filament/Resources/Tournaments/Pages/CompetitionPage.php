<?php

namespace App\Filament\Resources\Tournaments\Pages;

use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;

abstract class CompetitionPage extends Page
{
    protected Width|string|null $maxContentWidth = Width::Full;
}
