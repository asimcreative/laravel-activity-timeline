@if ($styled)
@once
<style>
    .activity-timeline { font-size: .9375rem; line-height: 1.5; }
    .activity-timeline__day + .activity-timeline__day { margin-top: 1.5rem; }
    .activity-timeline__date { font-size: .8125rem; font-weight: 600; letter-spacing: .02em; text-transform: uppercase; opacity: .7; margin: 0 0 .5rem; }
    .activity-timeline__list { list-style: none; margin: 0; padding: 0 0 0 1rem; border-left: 2px solid rgba(127, 127, 127, .3); }
    .activity-timeline__item { position: relative; padding: 0 0 1rem .75rem; }
    .activity-timeline__item::before { content: ""; position: absolute; left: calc(-1rem - 6px); top: .45rem; width: 10px; height: 10px; border-radius: 50%; background: currentColor; opacity: .55; }
    .activity-timeline__item--created::before { background: #16a34a; opacity: 1; }
    .activity-timeline__item--updated::before { background: #2563eb; opacity: 1; }
    .activity-timeline__item--deleted::before { background: #dc2626; opacity: 1; }
    .activity-timeline__item--restored::before { background: #d97706; opacity: 1; }
    .activity-timeline__summary { margin: 0; }
    .activity-timeline__time { font-size: .8125rem; opacity: .7; }
    .activity-timeline__changes { margin-top: .5rem; border-collapse: collapse; font-size: .8125rem; width: 100%; max-width: 40rem; }
    .activity-timeline__changes th, .activity-timeline__changes td { text-align: left; padding: .25rem .5rem; border: 1px solid rgba(127, 127, 127, .3); vertical-align: top; overflow-wrap: anywhere; }
    .activity-timeline__changes thead th { font-weight: 600; }
    .activity-timeline__old { text-decoration: line-through; opacity: .75; }
    .activity-timeline__empty { opacity: .7; }
</style>
@endonce
@endif
<div {{ $attributes->merge(['class' => 'activity-timeline']) }}>
    @forelse ($groups as $date => $items)
        <section class="activity-timeline__day">
            <h3 class="activity-timeline__date"><time datetime="{{ $date }}">{{ $formatDate($date) }}</time></h3>
            <ol class="activity-timeline__list">
                @foreach ($items as $activity)
                    <li class="activity-timeline__item activity-timeline__item--{{ \Illuminate\Support\Str::slug($activity->event) }}" data-event="{{ $activity->event }}">
                        <p class="activity-timeline__summary">{{ $activity->summary() }}</p>
                        @if ($activity->created_at)
                            <time class="activity-timeline__time" datetime="{{ $activity->created_at->toAtomString() }}">{{ $activity->created_at->format($timeFormat) }}</time>
                        @endif
                        @if ($changes && $activity->attributeChanges() !== [])
                            <table class="activity-timeline__changes">
                                <thead>
                                    <tr>
                                        <th scope="col">Field</th>
                                        <th scope="col">Before</th>
                                        <th scope="col">After</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($activity->attributeChanges() as $attribute => $change)
                                        <tr>
                                            <th scope="row">{{ \Illuminate\Support\Str::headline($attribute) }}</th>
                                            <td class="activity-timeline__old">{{ $formatValue($change['old']) }}</td>
                                            <td class="activity-timeline__new">{{ $formatValue($change['new']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <p class="activity-timeline__empty">{{ $empty }}</p>
    @endforelse
</div>
