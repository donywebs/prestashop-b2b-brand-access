<?php
declare(strict_types=1);
namespace Trep\B2BBrandAccess\Integration;
/** User-visible fixed message only. Never pass an exception from SQL or a payment provider. */
final class CartConflict extends \RuntimeException {}
