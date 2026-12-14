{* exp_sso: the page of a refused single sign-on request. $reason is a short code, never the token. *}
<div class="exp-sso exp-sso-error">
    <h1>{'Single sign-on'|i18n( 'extension/exp_sso' )}</h1>
    {switch match=$reason}
    {case match='ratelimit'}
        <p>{'Too many sign-in attempts from your address. Please wait a few minutes and try again.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {case match='disabled'}
        <p>{'This account cannot sign in here.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {case match='unknown-user'}
        <p>{'Your account is not known on this site yet.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {case match='audience'}
        <p>{'This site is not part of the sign-in group.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {case match='config'}
        <p>{'Single sign-on is not set up completely on this site.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {case}
        <p>{'The sign-in link is not valid any more. It may have expired or been used already.'|i18n( 'extension/exp_sso' )}</p>
    {/case}
    {/switch}
    <p class="exp-sso-reason">{'Reason'|i18n( 'extension/exp_sso' )}: <code>{$reason|wash}</code></p>
    {if $retry_uri}
        <p><a class="button" href={$retry_uri|ezurl}>{'Sign in again'|i18n( 'extension/exp_sso' )}</a></p>
    {/if}
</div>
