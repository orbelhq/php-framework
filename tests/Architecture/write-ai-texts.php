<?php

declare(strict_types=1);

use Orbel\Tests\Architecture\KernelPage;
use Orbel\Tests\Architecture\SkillPage;

require __DIR__ . '/../../vendor/autoload.php';

file_put_contents(KernelPage::FILE, KernelPage::text());

foreach (SkillPage::all() as $page) {
    file_put_contents($page->file, $page->text());
}
