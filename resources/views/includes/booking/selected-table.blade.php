@php
    $selectedTable = $this->selectedTable;
@endphp
<div class="d-flex flex-wrap align-items-center gap-3 border rounded p-3 mb-4">
    <div>
        <h5 class="text-muted mb-1">@lang('igniter.orange::default.booking.text_selected_table')</h5>
        @if($selectedTable)
            <h4 class="font-weight-normal mb-0">
                {{ $selectedTable['name'] }}
                @if(!empty($selectedTable['attributes']))
                    <small class="text-muted">&middot; {{ collect($selectedTable['attributes'])->pluck('name')->join(', ') }}</small>
                @endif
            </h4>
            @if(!empty($this->floorPlan['holdMinutes']))
                <div class="small text-muted">
                    {{ sprintf(lang('igniter.orange::default.booking.text_table_held'), $this->floorPlan['holdMinutes']) }}
                </div>
            @endif
        @else
            <h4 class="font-weight-normal mb-0">@lang('igniter.orange::default.booking.text_no_preference_selected')</h4>
        @endif
    </div>
    <button type="button" class="btn btn-outline-primary ms-auto" wire:click="onChangeTable">
        @lang('igniter.orange::default.booking.button_change_table')
    </button>
</div>
<x-igniter-orange::forms.error field="tableId" class="alert alert-danger" role="alert"/>
