@props(['waiting'])

{{-- Events sent while the page is not connected are lost, so it catches up after every reconnect, and on the first connection when it is already waiting for one. --}}
<div hidden wire:ignore x-data="{ hasMissedEvents: @js($waiting) }" x-init="window.Echo?.private('App.Models.User.{{ auth()->id() }}').subscribed(() => { if (hasMissedEvents) { $wire.$refresh() } hasMissedEvents = true })"></div>
