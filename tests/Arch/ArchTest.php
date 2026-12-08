<?php

arch('php')->preset()->php();

arch('security')->preset()->security();

arch('laravel')->preset()->laravel();

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();
