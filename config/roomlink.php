<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Start Grace Period
    |--------------------------------------------------------------------------
    |
    | How many minutes after its scheduled start a class may still be started
    | before it is logged as not started and its room is released for the rest
    | of the class time.
    |
    */

    'start_grace_minutes' => (int) env('ROOMLINK_START_GRACE_MINUTES', 15),

];
