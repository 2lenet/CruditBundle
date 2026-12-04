<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

/**
 * A record of the tests of "Save and create a new item": new while it has no id, modified once it has one.
 */
class SaveAndNewRecord
{
    public ?string $name = null;

    public ?int $id = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
