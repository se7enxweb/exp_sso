{* exp_sso: sign-in and sign-out links for the page layout of a member site (or the login site).
   {include uri='design:expsso/links.tpl'}
   The return path is the current page; the views check it again. *}
{def $exp_sso_return=concat( '/', $module_result.uri|explode( '?' ).0|trim( '/' ) )}
{if $current_user.is_logged_in}
    <a class="exp-sso-logout" href={concat( '/expsso/logout?r=', $exp_sso_return|rawurlencode )|ezurl}>{'Sign out everywhere'|i18n( 'extension/exp_sso' )}</a>
{else}
    <a class="exp-sso-login" href={concat( '/expsso/login?r=', $exp_sso_return|rawurlencode )|ezurl}>{'Sign in'|i18n( 'extension/exp_sso' )}</a>
{/if}
{undef $exp_sso_return}
