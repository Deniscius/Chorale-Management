<div x-data="confirmDialog" x-on:confirm-open.window="show($event)" x-on:confirm-close="close()">
    <template x-if="request">
        <x-modal-panel close-event="confirm-close" size="sm">
            <x-slot name="title"><span x-text="request?.title"></span></x-slot>
            <x-slot name="subtitle"><span x-text="request?.message"></span></x-slot>
            <div class="flex justify-end gap-3">
                <button type="button" x-on:click="close()" x-text="request?.cancelLabel" class="btn btn-secondary"></button>
                <button type="button" x-on:click="accept()" x-text="request?.label" :class="request?.buttonClass"></button>
            </div>
        </x-modal-panel>
    </template>
</div>
