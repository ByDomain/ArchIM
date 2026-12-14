<?php

declare(strict_types=1);

namespace ArchIM\Testing\Behat;

/** A failed assertion of a Behat context: its message says what was expected and what was found. */
final class ExpectationFailed extends \RuntimeException {}
