<?php

namespace App\Livewire;

use Livewire\Component;

class PublicNavigation extends Component
{
    public bool $open = false;

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function render()
    {
        return view('livewire.public-navigation');
    }
}
