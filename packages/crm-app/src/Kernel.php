<?php

declare(strict_types=1);

namespace ArchIM\CrmApp;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * CRM's runtime package: a kernel enabling the runtime's and CRM's bundles (`config/bundles.php`), configured
 * from the environment (`config/packages/`), with their routes (`config/routes.php`).
 * It holds no other code (ADR 0024).
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
