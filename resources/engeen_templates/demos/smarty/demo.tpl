{* Smarty: escape explicitly with |escape (or enable $smarty->escape_html). *}
<div class="card-body">
    <h5 class="card-title">{$title|escape}</h5>
    <ul class="mb-2">
        {foreach $items as $item}
            <li>{$item@iteration}. {$item|escape}</li>
        {/foreach}
    </ul>
    <p class="mb-1">Escaped input: <code>{$userInput|escape}</code></p>
    {if $showTip}<p class="text-muted small mb-0">Tip: {$tip|escape}</p>{/if}
</div>
