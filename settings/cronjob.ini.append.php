<?php /* #?ini charset="utf-8"?

# The cron part "expsso": delivers the hive events of a login site (with retries), runs the reconcile sweep and
# removes old nonces, rate counters and event ids. Run it every minute or two on the login site and once an hour on a
# member site (only the clean-up applies there):
#   systemd timer (recommended): ExecStart=/usr/bin/php runcronjobs.php -q expsso  (OnCalendar=*:0/1)
#   cron:                        * * * * * cd <installation> && php runcronjobs.php -q expsso
[CronjobSettings]
ExtensionDirectories[]=exp_sso

[CronjobPart-expsso]
Scripts[]
Scripts[]=expsso.php

*/ ?>
