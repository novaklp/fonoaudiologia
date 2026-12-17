@props(['name'])
@php
    // Only repository-owned SVGs from the reviewed library may be rendered.
    $icons = ['layout-dashboard','users','receipt-text','calendar-days','heart-pulse','list-filter','user-round-cog','settings-2','panel-left-close','menu','log-out','search','plus','x','arrow-up-right','file-text','shield-check','sun','moon','ellipsis'];
    abort_unless(in_array($name, $icons, true), 500);
    $svg = file_get_contents(resource_path('icons/lucide/'.$name.'.svg'));
    $content = substr($svg, strpos($svg, '>') + 1);
    $content = substr($content, 0, strrpos($content, '</svg>'));
@endphp
<svg {{ $attributes->class(['icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $content !!}</svg>
