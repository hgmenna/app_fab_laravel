<?php

namespace App\View\Components\Competition;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Score extends Component
{
    public bool $isWinner;

    public bool $isLive;

    public function __construct(
        public int|string|null $points = null,
        ?int $target = null,
        bool $confirmed = false,
        bool $live = false,
        ?bool $winner = null,
    ) {
        $this->isWinner = $winner ?? ($confirmed && $points !== null && $target !== null && (int) $points === $target);
        $this->isLive = $live && ! $confirmed;
    }

    public function render(): View
    {
        return view('components.competition.score');
    }
}
