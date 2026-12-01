<?php
declare(strict_types=1);

/** Future consumers can describe controlled embeds without executing arbitrary editorial HTML. */
function astronomyContentWidgetDescriptors(string $markdown): array
{
    $widgets = [];
    foreach (astronomyContentMarkdownComponents($markdown) as $component) {
        if (($component['type'] ?? '') !== 'embed') continue;
        $attributes = $component['attributes'] ?? [];
        if (!is_array($attributes) || array_keys($attributes) !== ['url']) continue;
        $widget=acWidgetFromUrl((string)$attributes['url'],true);
        if($widget!==null){$widgets[]=$widget;continue;}
        $embed = astronomyContentResolveEmbedUrl($attributes['url']);
        if ($embed === null) continue;
        $widgets[] = ['version' => 1, 'kind' => 'controlled-embed', 'url' => $embed['url'],
            'title' => $embed['title'], 'fallback' => ['kind' => 'link', 'url' => $embed['url']],
            'requires_network' => true];
    }
    return $widgets;
}
