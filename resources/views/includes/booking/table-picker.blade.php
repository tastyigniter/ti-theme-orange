@php
    $floorPlan = $this->floorPlan;
    $areas = $floorPlan['areas'] ?? [];
    $attributes = $floorPlan['attributes'] ?? [];
    $selectedTableId = $tableId ?? ($floorPlan['selectedTableId'] ?? null);
@endphp
<p>
    {{ sprintf(lang('igniter.orange::default.booking.text_table_msg'),
        $guest,
        make_carbon($date.' '.$time)->isoFormat(lang('system::lang.moment.date_time_format_long'))
    ) }}
</p>

<div
    class="table-picker"
    x-data="{
        view: 'map',
        filters: [],
        selected: @js($selectedTableId),
        matches(ids) { return this.filters.every((id) => ids.includes(id)) },
    }"
>
    <x-igniter-orange::forms.error field="tableId" class="alert alert-danger" role="alert"/>

    @if(empty($areas))
        <p class="text-muted">@lang('igniter.orange::default.booking.text_no_tables')</p>
    @else
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
            @if(!empty($attributes))
                <fieldset class="table-picker-filters">
                    <legend class="fs-6 fw-semibold mb-1">@lang('igniter.orange::default.booking.text_filter_tables')</legend>
                    @foreach($attributes as $attribute)
                        <div class="form-check form-check-inline">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                id="table-attribute-{{ $attribute['id'] }}"
                                value="{{ $attribute['id'] }}"
                                x-model.number="filters"
                            />
                            <label class="form-check-label" for="table-attribute-{{ $attribute['id'] }}">
                                @if($attribute['icon'])<i class="{{ $attribute['icon'] }}" aria-hidden="true"></i>@endif
                                {{ $attribute['name'] }}
                            </label>
                        </div>
                    @endforeach
                </fieldset>
            @endif
            <div class="btn-group" role="group" aria-label="{{ __('igniter.orange::default.booking.text_table_heading') }}">
                <button
                    type="button"
                    class="btn btn-outline-primary"
                    :class="{ 'active': view === 'map' }"
                    :aria-pressed="view === 'map'"
                    x-on:click="view = 'map'"
                >@lang('igniter.orange::default.booking.text_view_map')</button>
                <button
                    type="button"
                    class="btn btn-outline-primary"
                    :class="{ 'active': view === 'list' }"
                    :aria-pressed="view === 'list'"
                    x-on:click="view = 'list'"
                >@lang('igniter.orange::default.booking.text_view_list')</button>
            </div>
        </div>

        <div x-show="view === 'map'">
            @foreach($areas as $area)
                @php
                    $viewBox = $area['viewBox'];
                @endphp
                <section class="table-picker-area mb-3" aria-labelledby="table-area-{{ $area['id'] }}">
                    <h2 class="h6" id="table-area-{{ $area['id'] }}">{{ $area['name'] }}</h2>
                    <svg
                        class="table-picker-map"
                        viewBox="{{ $viewBox['x'] }} {{ $viewBox['y'] }} {{ $viewBox['width'] }} {{ $viewBox['height'] }}"
                        role="group"
                        aria-label="{{ sprintf(lang('igniter.orange::default.booking.text_floor_plan_for'), $area['name']) }}"
                    >
                        @foreach($area['items'] as $item)
                            <g
                                class="table-picker-item"
                                transform="translate({{ $item['x'] }} {{ $item['y'] }}) rotate({{ $item['rotation'] }})"
                                aria-hidden="true"
                            >
                                @if($item['shape'] === 'round')
                                    <ellipse cx="{{ $item['width'] / 2 }}" cy="{{ $item['height'] / 2 }}" rx="{{ $item['width'] / 2 }}" ry="{{ $item['height'] / 2 }}"/>
                                @else
                                    <rect width="{{ $item['width'] }}" height="{{ $item['height'] }}" rx="2"/>
                                @endif
                                <text x="{{ $item['width'] / 2 }}" y="{{ $item['height'] / 2 }}">{{ $item['name'] }}</text>
                            </g>
                        @endforeach
                        @foreach($area['tables'] as $table)
                            @php
                                $attributeIds = collect($table['attributes'])->pluck('id')->all();
                                $attributeNames = collect($table['attributes'])->pluck('name')->join(', ');
                                $isSelected = $selectedTableId === $table['id'];
                                $label = collect([
                                    $table['name'],
                                    sprintf(lang('igniter.orange::default.booking.text_seats'), $table['minCapacity'], $table['maxCapacity']),
                                    $attributeNames,
                                    lang($isSelected ? 'igniter.orange::default.booking.text_selected' : ($table['available'] ? 'igniter.orange::default.booking.text_available' : 'igniter.orange::default.booking.text_unavailable')),
                                ])->filter()->join(', ');
                            @endphp
                            <g
                                wire:key="table-map-{{ $table['id'] }}"
                                @class([
                                    'table-picker-table',
                                    'is-available' => $table['available'],
                                    'is-unavailable' => !$table['available'],
                                    'is-selected' => $isSelected,
                                ])
                                :class="{ 'is-dimmed': !matches(@js($attributeIds)) }"
                                transform="translate({{ $table['x'] }} {{ $table['y'] }}) rotate({{ $table['rotation'] }})"
                                @if($table['available'])
                                    role="button"
                                    tabindex="0"
                                    wire:click="onSelectTable({{ $table['id'] }})"
                                    x-on:keydown.enter.prevent="$wire.onSelectTable({{ $table['id'] }})"
                                    x-on:keydown.space.prevent="$wire.onSelectTable({{ $table['id'] }})"
                                @else
                                    role="img"
                                    aria-disabled="true"
                                @endif
                                aria-label="{{ $label }}"
                            >
                                <title>{{ $label }}</title>
                                @if($table['shape'] === 'round')
                                    <circle
                                        cx="{{ $table['offsetX'] + $table['width'] / 2 }}"
                                        cy="{{ $table['offsetY'] + $table['height'] / 2 }}"
                                        r="{{ $table['width'] / 2 }}"
                                    />
                                @else
                                    <rect
                                        x="{{ $table['offsetX'] }}"
                                        y="{{ $table['offsetY'] }}"
                                        width="{{ $table['width'] }}"
                                        height="{{ $table['height'] }}"
                                        rx="4"
                                    />
                                @endif
                                <text
                                    x="{{ $table['offsetX'] + $table['width'] / 2 }}"
                                    y="{{ $table['offsetY'] + $table['height'] / 2 }}"
                                    aria-hidden="true"
                                >{{ $table['name'] }}</text>
                            </g>
                        @endforeach
                    </svg>
                </section>
            @endforeach
            <ul class="table-picker-legend list-inline small text-muted" aria-hidden="true">
                <li class="list-inline-item"><span class="legend-swatch is-available"></span> @lang('igniter.orange::default.booking.text_available')</li>
                <li class="list-inline-item"><span class="legend-swatch is-unavailable"></span> @lang('igniter.orange::default.booking.text_unavailable')</li>
                <li class="list-inline-item"><span class="legend-swatch is-selected"></span> @lang('igniter.orange::default.booking.text_selected')</li>
            </ul>
        </div>

        <form x-show="view === 'list'" x-cloak x-on:submit.prevent="selected && $wire.onSelectTable(selected)">
            @foreach($areas as $area)
                <fieldset class="mb-3">
                    <legend class="h6">{{ $area['name'] }}</legend>
                    <ul class="list-group">
                        @foreach($area['tables'] as $table)
                            @php
                                $attributeIds = collect($table['attributes'])->pluck('id')->all();
                            @endphp
                            <li
                                wire:key="table-list-{{ $table['id'] }}"
                                class="list-group-item"
                                x-show="matches(@js($attributeIds))"
                            >
                                <div class="form-check">
                                    <input
                                        class="form-check-input"
                                        type="radio"
                                        name="table_id"
                                        id="table-option-{{ $table['id'] }}"
                                        value="{{ $table['id'] }}"
                                        x-model.number="selected"
                                        @disabled(!$table['available'])
                                        aria-describedby="table-option-{{ $table['id'] }}-details"
                                    />
                                    <label class="form-check-label fw-semibold" for="table-option-{{ $table['id'] }}">
                                        {{ $table['name'] }}
                                    </label>
                                    <div class="small text-muted" id="table-option-{{ $table['id'] }}-details">
                                        {{ sprintf(lang('igniter.orange::default.booking.text_seats'), $table['minCapacity'], $table['maxCapacity']) }}
                                        @foreach($table['attributes'] as $attribute)
                                            &middot; {{ $attribute['name'] }}
                                        @endforeach
                                        &middot; @lang($table['available'] ? 'igniter.orange::default.booking.text_available' : 'igniter.orange::default.booking.text_unavailable')
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
            @endforeach
            <button type="submit" class="btn btn-primary" :disabled="!selected">
                @lang('igniter.orange::default.booking.button_choose_table')
            </button>
        </form>
    @endif

    <div class="mt-3">
        <button type="button" class="btn btn-link px-0" wire:click="onSkipTable">
            @lang('igniter.orange::default.booking.button_no_preference')
        </button>
    </div>
</div>
