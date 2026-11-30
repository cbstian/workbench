{{--
    Link to a task that opens it in the task panel (Tasks\TaskPanel), which
    the page must include. The href keeps the task's own address, so
    Ctrl/Cmd/Shift-click, middle click and "copy link" still reach the task page.

    Props:
    - task: the task (needs its uuid).
--}}
@props(['task'])

<a href="{{ route('tasks.show', $task) }}"
   x-on:click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey)) { $event.preventDefault(); $event.stopPropagation(); $dispatch('task-panel-open', { task: @js($task->uuid) }) }"
   {{ $attributes }}>{{ $slot }}</a>
