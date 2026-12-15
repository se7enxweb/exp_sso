<?php
/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_sso
 */

class exp_ssoInfo
{
    /** The release of exp_sso (also in extension.xml) */
    const VERSION = '1.0.3';

    static function info()
    {
        return array(
            'Name' => '<a href="https://github.com/se7enxweb/exp_sso">Exponential Single Sign-On</a>',
            'Version' => "1.0.3",
            'Official status' => "Supported",
            'Copyright' => 'Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.',
            'License' => 'GNU General Public License v2.0 (or any later version)',
            'Info_url' => 'https://github.com/se7enxweb/exp_sso',
        );
    }
}
