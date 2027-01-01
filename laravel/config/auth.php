<?php
return [
 'defaults'=>['guard'=>'web','passwords'=>'identities'],
 'guards'=>['web'=>['driver'=>'session','provider'=>'identities']],
 'providers'=>['identities'=>['driver'=>'eloquent','model'=>App\Models\Identity::class]],
 'passwords'=>['identities'=>['provider'=>'identities','table'=>'identity_reset_tokens','expire'=>1440,'throttle'=>60]],
 'password_timeout'=>10800,
];
