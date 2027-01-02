<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Container;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Tests\NewProject;

/**
 * A project with two classes for an interface, and the lines that a test gives.
 * PHP knows a class once, so each project has its own namespace.
 */
final readonly class PaymentProject
{
    private const array CLASSES = [
        'Payments/Application/PaymentGateway' => 'interface PaymentGateway {}',
        'Payments/Application/Pay' => 'final readonly class Pay {}',
        'Orders/Application/StockGateway' => 'interface StockGateway {}',
        'Payments/Infrastructure/CardPayments'
            => 'final readonly class CardPayments implements \%s\Payments\Application\PaymentGateway {}',
        'Payments/Infrastructure/CashPayments'
            => 'final readonly class CashPayments implements \%s\Payments\Application\PaymentGateway {}',
        'Payments/Infrastructure/PaymentPrinter' => 'final readonly class PaymentPrinter {}',
    ];

    public ProjectFolder $folder;

    private string $namespace;

    /** @param string $lines of `Bindings.php`, where the names begin with `Payments` or `Orders` */
    public function __construct(string $lines)
    {
        $this->namespace = 'Project' . bin2hex(random_bytes(4));
        $this->folder = new ProjectFolder(NewProject::empty());

        foreach (self::CLASSES as $path => $code) {
            $namespace = strtr("{$this->namespace}/" . dirname($path), '/', '\\');
            require $this->write($path, "namespace {$namespace}; " . sprintf($code, $this->namespace));
        }

        $this->write(
            'Payments/Infrastructure/Bindings',
            "use Orbel\\Composition\\Bind; use {$this->namespace}\\{Orders, Payments}; {$lines}",
        );
    }

    private function write(string $path, string $code): string
    {
        $file = "{$this->folder->root}/src/{$path}.php";

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), recursive: true);
        }

        file_put_contents($file, "<?php {$code}");

        return $file;
    }

    /** @return class-string */
    public function gateway(): string
    {
        $name = "{$this->namespace}\\Payments\\Application\\PaymentGateway";

        return interface_exists($name) ? $name : throw new LogicException("{$name} is not loaded.");
    }
}
