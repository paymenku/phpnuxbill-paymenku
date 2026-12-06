{include file="customer/header.tpl"}
<div class="row">
    <div class="col-md-6 col-md-offset-3">
        <div class="panel panel-info panel-hovered">
            <div class="panel-heading">{Lang::T('Payment Channel')}</div>
            <div class="panel-body">
                <p>{Lang::T('Amount')}: <b>{Lang::moneyFormat($amount)}</b></p>
                {if !$channels}
                    <div class="alert alert-warning">{Lang::T('No payment channel available, please contact admin')}</div>
                {/if}
                <div class="list-group">
                    {foreach $channels as $channel}
                        {if $channel['available']}
                            <a href="{Text::url('order/buy/')}{$path}/{$channel['code']}" class="list-group-item"
                                onclick="return ask(this, '{$channel['name']}?')">
                                <img src="{$channel['icon']}" alt="" height="24" style="margin-right:8px">
                                <b>{$channel['name']}</b>
                                {if $channel['customer_fee'] > 0}
                                    <span class="pull-right text-muted">+ {Lang::T('Fee')} {Lang::moneyFormat($channel['customer_fee'])}</span>
                                {/if}
                            </a>
                        {else}
                            <span class="list-group-item disabled">
                                <img src="{$channel['icon']}" alt="" height="24" style="margin-right:8px">
                                {$channel['name']}
                                <span class="pull-right">{Lang::T('Min')} {Lang::moneyFormat($channel['min_amount'])}</span>
                            </span>
                        {/if}
                    {/foreach}
                </div>
            </div>
        </div>
    </div>
</div>
{include file="customer/footer.tpl"}
