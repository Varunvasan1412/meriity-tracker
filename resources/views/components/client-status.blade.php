{{-- A status in the client's words. Our working stages share one mark, so the mark gives nothing extra away. --}}
@props(['value', 'kind' => 'task'])
@php($text = config("teams.client_{$kind}_statuses.$value"))
<x-status :value="$kind === 'issue' ? $value : ['Planned' => 'ready', 'In progress' => 'in_progress', 'Waiting for you' => 'client_review', 'Done' => 'completed'][$text]" :kind="$kind" :text="$text" />
