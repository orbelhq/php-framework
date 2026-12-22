<?php

declare(strict_types=1);

namespace Shop\Users\Infrastructure;

use Orbel\Data\Model;
use Orbel\Data\Repository;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Domain\RefusedException;
use Orbel\Http\Date;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Orbel\Http\Resource;
use Orbel\Routing\Router;
use Orbel\Session\Session;
use Orbel\Validation\ValidationException;
use PDO;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\MiddlewareInterface;

final class EveryConcern
{
    /** One name on each line, from line 32 on. */
    private const array NAMES = [
        Model::class,
        Repository::class,
        Storage::class,
        Table::class,
        Database::class,
        HttpException::class,
        Input::class,
        Json::class,
        Resource::class,
        Router::class,
        Session::class,
        PDO::class,
        PDOException::class,
        ResponseInterface::class,
        ServerRequestInterface::class,
        UploadedFileInterface::class,
        MiddlewareInterface::class,
        Date::class,
        ValidationException::class,
        RefusedException::class,
    ];
}
