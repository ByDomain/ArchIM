<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

/** The person's tokens are gone or can no longer be refreshed: they sign in again. */
final class SignInRequired extends \RuntimeException {}
