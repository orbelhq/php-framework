<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

final class AddReportInput
{
    public string $content;

    public Outcome $outcome = Outcome::Done;
}
