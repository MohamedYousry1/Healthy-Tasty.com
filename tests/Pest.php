<?php

use Tests\TestCase;

/*
| Feature tests written in Pest syntax bind to the application TestCase.
| Existing PHPUnit classes keep their own base class.
*/

pest()->extend(TestCase::class)->in('Feature');
