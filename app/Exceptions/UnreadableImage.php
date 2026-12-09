<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The uploaded bytes aren't an accepted image or can't be decoded: the
 * user's mistake, unlike a server fault while re-encoding.
 */
class UnreadableImage extends RuntimeException {}
