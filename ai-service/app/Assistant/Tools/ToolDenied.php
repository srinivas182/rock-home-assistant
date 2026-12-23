<?php

namespace App\Assistant\Tools;

use RuntimeException;

/** Thrown when an actor asks for data outside their access. */
final class ToolDenied extends RuntimeException {}
