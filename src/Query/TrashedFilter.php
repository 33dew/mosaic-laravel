<?php

namespace Mosaic\Query;

enum TrashedFilter: string
{
    case With = 'with';
    case Only = 'only';
    case Without = 'without';
}
