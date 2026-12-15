<?php

declare(strict_types=1);

namespace ArchIM\DemoApp;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * ArchIM's demo (ADR 0019): a backend for frontend that signs people in at the OpenID Connect provider and shows what
 * the modules' HTTP APIs give, calling them with the person's access token. It reads and changes nothing but through
 * those APIs, and holds none of the modules' code.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
