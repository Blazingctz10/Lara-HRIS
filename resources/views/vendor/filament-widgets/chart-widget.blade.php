@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\Contracts\Support\Htmlable;

    $color = $this->getColor();
    $heading = $this->getHeading();
    $description = $this->getDescription();
    $filters = $this->getFilters();
    $isCollapsible = $this->isCollapsible();
    $type = $this->getType();
    $maxHeight = $this->getMaxHeight();
    $hasMaxHeight = filled($maxHeight) && $maxHeight !== '100%';
    $isEmpty = $this->isEmpty();
    $chartAssistiveContent = $isEmpty ? null : $this->getChartAssistiveContent();
    $hasChartAssistiveContent = is_string($chartAssistiveContent)
        ? filled($chartAssistiveContent)
        : ($chartAssistiveContent !== null);

    // The chart paints onto a `<canvas>`, which exposes no internal structure, so build an accessible
    // name from the widget's heading and description for the surrounding `role="img"` element.
    $chartAccessibleLabel = trim(implode('. ', array_filter([
        $heading instanceof Htmlable ? strip_tags($heading->toHtml()) : $heading,
        $description instanceof Htmlable ? strip_tags($description->toHtml()) : $description,
    ], fn ($value): bool => filled($value))));
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section
        :description="$description"
        :heading="$heading"
        :collapsible="$isCollapsible"
    >
        @if ($filters || method_exists($this, 'getFiltersForm'))
            <x-slot name="afterHeader">
                @if ($filters)
                    @php
                        $activeFilterKey = (string) ($this->filter ?? array_key_first($filters));
                        $activeFilterLabel = $filters[$activeFilterKey] ?? reset($filters);
                    @endphp
                    <x-filament::dropdown
                        placement="bottom-end"
                        shift
                        width="xs"
                        class="fi-wi-chart-filter"
                    >
                        <x-slot name="trigger">
                            <button
                                type="button"
                                aria-label="{{ __('filament-widgets::chart.filter.label') }}"
                                class="fi-btn fi-size-sm inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                                style="background: var(--bento-surface); border: 1px solid var(--bento-border-strong); color: var(--bento-text);"
                            >
                                <span>{{ $activeFilterLabel }}</span>
                                <x-filament::icon
                                    icon="heroicon-m-chevron-down"
                                    class="h-4 w-4 opacity-70"
                                />
                            </button>
                        </x-slot>

                        <x-filament::dropdown.list>
                            @foreach ($filters as $value => $label)
                                @php
                                    $isSelected = $activeFilterKey === (string) $value;
                                @endphp
                                <x-filament::dropdown.list.item
                                    :color="$isSelected ? 'primary' : 'gray'"
                                    :icon="$isSelected ? 'heroicon-m-check' : null"
                                    wire:click="$set('filter', {{ \Illuminate\Support\Js::from((string) $value) }})"
                                    x-on:click="close()"
                                >
                                    {{ $label }}
                                </x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                @endif

                @if (method_exists($this, 'getFiltersForm'))
                    <x-filament::dropdown
                        :menu="false"
                        placement="bottom-end"
                        shift
                        width="xs"
                        class="fi-wi-chart-filter"
                    >
                        <x-slot name="trigger">
                            {{ $this->getFiltersTriggerAction() }}
                        </x-slot>

                        <div class="fi-wi-chart-filter-content">
                            {{ $this->getFiltersForm() }}

                            @if (method_exists($this, 'hasDeferredFilters') && $this->hasDeferredFilters())
                                <div
                                    class="fi-wi-chart-filter-content-actions-ctn"
                                >
                                    {{ $this->getFiltersApplyAction() }}

                                    {{ $this->getFiltersResetAction() }}
                                </div>
                            @endif
                        </div>
                    </x-filament::dropdown>
                @endif
            </x-slot>
        @endif

        <div
            x-data="{ isLoading: true }"
            x-on:async-component-ready.stop="isLoading = false"
            x-bind:data-loading="isLoading"
            data-loading="true"
            class="fi-async-component"
            @if ($pollingInterval = $this->getPollingInterval())
                wire:poll.{{ $pollingInterval }}="updateChartData"
            @endif
            @if ($isEmpty)
                style="display: none"
            @endif
        >
            <div
                x-show="isLoading"
                role="status"
                aria-live="polite"
                aria-busy="true"
                x-bind:aria-busy="isLoading ? 'true' : 'false'"
                class="fi-async-component-loading"
            >
                <span class="fi-sr-only">
                    {{ __('filament::loading.label') }}
                </span>

                <div aria-hidden="true" class="fi-loading-placeholder-content">
                    {{ $this->getLoadingPlaceholder() ?? view('filament::components.loading-placeholder') }}
                </div>
            </div>

            <div
                x-bind:inert="isLoading"
                x-bind:aria-hidden="isLoading"
                inert
                aria-hidden="true"
                class="fi-wi-chart-image fi-async-component-content"
                @if (filled($chartAccessibleLabel))
                    role="img"
                    aria-label="{{ $chartAccessibleLabel }}"
                @endif
            >
                <div
                    x-load
                    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                    wire:ignore
                    data-chart-type="{{ $type }}"
                    x-data="chart({
                                cachedData: @js($this->getCachedData()),
                                options: @js($this->getOptions()),
                                type: @js($type),
                            })"
                    {{
                        (new FilamentComponentAttributeBag)
                            ->color(ChartWidgetComponent::class, $color)
                            ->class([
                                'fi-wi-chart-frame',
                                'fi-wi-chart-canvas-ctn',
                                'fi-wi-chart-frame-no-aspect-ratio' => $hasMaxHeight,
                            ])
                    }}
                >
                    <canvas
                        x-ref="canvas"
                        aria-hidden="true"
                        @style([
                            'width: 100%',
                            'height: 100%; max-height: 100%' => ! $hasMaxHeight,
                            ('max-height: ' . e($maxHeight)) => $hasMaxHeight,
                        ])
                    ></canvas>

                    {{--
                        Chart.js paints the chart onto the canvas, where a stylesheet cannot reach it. These empty
                        elements carry the colors it should use, so that a theme can set them with an ordinary
                        `color` declaration and they follow light and dark mode like any other element.
                    --}}
                    <span
                        aria-hidden="true"
                        x-ref="backgroundColorElement"
                        class="fi-wi-chart-bg-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="borderColorElement"
                        class="fi-wi-chart-border-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="gridColorElement"
                        class="fi-wi-chart-grid-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="textColorElement"
                        class="fi-wi-chart-text-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="tooltipBackgroundColorElement"
                        class="fi-wi-chart-tooltip-bg-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="tooltipTextColorElement"
                        class="fi-wi-chart-tooltip-text-color"
                    ></span>

                    <span
                        aria-hidden="true"
                        x-ref="tooltipBorderColorElement"
                        class="fi-wi-chart-tooltip-border-color"
                    ></span>
                </div>
            </div>

            @if ($hasChartAssistiveContent)
                <div class="fi-wi-chart-assistive-content fi-sr-only">
                    @if (is_string($chartAssistiveContent))
                        <p>{{ $chartAssistiveContent }}</p>
                    @else
                        {{ $chartAssistiveContent }}
                    @endif
                </div>
            @endif
        </div>

        @if ($isEmpty)
            @if ($emptyState = $this->getEmptyState())
                {{ $emptyState }}
            @else
                <div
                    @class([
                        'fi-wi-chart-frame',
                        'fi-wi-chart-frame-no-aspect-ratio' => $hasMaxHeight,
                    ])
                    @style([
                        ('min-height: ' . e($maxHeight)) => $hasMaxHeight,
                    ])
                >
                    <x-filament::empty-state
                        :contained="false"
                        :description="$this->getEmptyStateDescription()"
                        :heading="$this->getEmptyStateHeading()"
                        :icon="$this->getEmptyStateIcon()"
                        icon-color="gray"
                    >
                        @if ($emptyStateActions = $this->getEmptyStateActions())
                            <x-slot name="footer">
                                <x-filament::actions
                                    :actions="$emptyStateActions"
                                    alignment="center"
                                />
                            </x-slot>
                        @endif
                    </x-filament::empty-state>
                </div>
            @endif
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
