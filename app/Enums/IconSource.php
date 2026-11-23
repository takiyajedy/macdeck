<?php

declare(strict_types=1);

namespace App\Enums;

enum IconSource: string
{
    /** Extracted from the installed .app bundle. */
    case Auto = 'auto';

    /** A Lucide line icon, drawn in a tinted tile. */
    case Line = 'line';

    /** A png/webp/svg uploaded from the tablet. */
    case Upload = 'upload';
}
