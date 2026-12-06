{include file="sections/header.tpl"}

<form class="form-horizontal" method="post" role="form" action="{Text::url('paymentgateway/paymenku')}">
    <input type="hidden" name="csrf_token" value="{$csrf_token}">
    <div class="row">
        <div class="col-sm-12 col-md-12">
            <div class="panel panel-primary panel-hovered panel-stacked mb30">
                <div class="panel-heading">Paymenku</div>
                <div class="panel-body">
                    <div class="form-group">
                        <label class="col-md-2 control-label">API Key</label>
                        <div class="col-md-6">
                            <input type="password" class="form-control" id="paymenku_api_key" name="paymenku_api_key"
                                autocomplete="new-password"
                                placeholder="{if $_c['paymenku_api_key']}{Lang::T('Saved')}: {substr($_c['paymenku_api_key'], 0, 8)}… ({Lang::T('leave blank to keep')}){else}sk_live_… / sk_test_…{/if}">
                        </div>
                        <p class="help-block col-md-4">
                            {if $key_mode == 'live'}<span class="label label-success">LIVE</span>
                            {elseif $key_mode == 'test'}<span class="label label-warning">SANDBOX</span>
                            {/if}
                            {Lang::T('sk_test_ for sandbox, sk_live_ for production (requires KYC)')}
                        </p>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">Webhook Secret</label>
                        <div class="col-md-6">
                            <input type="password" class="form-control" id="paymenku_webhook_secret"
                                name="paymenku_webhook_secret" autocomplete="new-password"
                                placeholder="{if $_c['paymenku_webhook_secret']}{Lang::T('Saved')} ({Lang::T('leave blank to keep')}){/if}">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Callback URL')}</label>
                        <div class="col-md-6">
                            <input type="text" readonly class="form-control" onclick="this.select()"
                                value="{$callback_url}">
                        </div>
                        <p class="help-block col-md-4">{Lang::T('Set this URL as the callback URL in your Paymenku dashboard')}</p>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Reference Prefix')}</label>
                        <div class="col-md-6">
                            <input type="text" class="form-control" name="paymenku_reference_prefix" maxlength="10"
                                value="{if $_c['paymenku_reference_prefix']}{$_c['paymenku_reference_prefix']}{else}NUX{/if}">
                        </div>
                        <p class="help-block col-md-4">{Lang::T('Use a different prefix for each PHPNuxBill install that shares one Paymenku account')}</p>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Sandbox Activation')}</label>
                        <div class="col-md-6">
                            <select name="paymenku_sandbox_activation" class="form-control">
                                <option value="no" {if $_c['paymenku_sandbox_activation'] != 'yes'}selected{/if}>{Lang::T('No')}</option>
                                <option value="yes" {if $_c['paymenku_sandbox_activation'] == 'yes'}selected{/if}>{Lang::T('Yes')}</option>
                            </select>
                        </div>
                        <p class="help-block col-md-4">{Lang::T('Activate packages when a sandbox payment is completed. Use only on a test install.')}</p>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label">{Lang::T('Channels')}</label>
                        <div class="col-md-6">
                            {if $channel_error}
                                <div class="alert alert-danger">{$channel_error}</div>
                            {elseif !$channels}
                                <p class="form-control-static">{Lang::T('Save your API Key first to load active channels')}</p>
                            {/if}
                            {foreach $channels as $channel}
                                <div class="checkbox">
                                    <label>
                                        <input type="checkbox" name="paymenku_channel[]" value="{$channel['code']}"
                                            {if in_array($channel['code'], $enabled_channels)}checked{/if}>
                                        {$channel['name']}
                                        <small class="text-muted">({$channel['group']}, fee {$channel['fee_mode']})</small>
                                    </label>
                                </div>
                            {/foreach}
                        </div>
                        <p class="help-block col-md-4">{Lang::T('Only channels active on your Paymenku merchant are listed')}</p>
                    </div>
                    <div class="form-group">
                        <div class="col-lg-offset-2 col-lg-10">
                            <button class="btn btn-primary" type="submit">{Lang::T('Save Change')}</button>
                            <a class="btn btn-info" href="https://paymenku.com" target="_blank" rel="noopener">{Lang::T('Paymenku Register')}</a>
                            <a class="btn btn-default" href="https://docs.paymenku.com" target="_blank" rel="noopener">{Lang::T('Documentation')}</a>
                        </div>
                    </div>
                    <p>{Lang::T('For hotspot users, allow these hosts in the walled garden')}:</p>
                    <pre>/ip hotspot walled-garden
add dst-host=paymenku.com
add dst-host=*.paymenku.com</pre>
                </div>
            </div>
        </div>
    </div>
</form>
{include file="sections/footer.tpl"}
