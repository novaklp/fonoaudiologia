@props(['label','model','type'=>'text','step'=>null,'wide'=>false,'live'=>false,'state'=>null,'blur'=>false])
@php($fieldId='field-'.str_replace('.','-',$model))
@php($stateLabel=['extracted'=>'✓ Leído del archivo','missing'=>'Falta completar','profile'=>'De la ficha'][$state] ?? null)
@php($wireInputDirective=$live ? 'wire:model.live' : ($blur || $state==='missing' ? 'wire:model.blur' : 'wire:model'))
@php($wireSelectDirective=($live || $state==='missing') ? 'wire:model.live' : 'wire:model')
<label @class(['wide'=>$wide, 'field-state-'.$state => in_array($state, ['extracted', 'missing', 'profile'], true)]) for="{{ $fieldId }}"><span class="field-label-row"><span id="{{ $fieldId }}-label">{{ $label }}</span>@if($stateLabel)<span class="field-pill field-pill-{{ $state }}">{{ $stateLabel }}</span>@endif</span>
@if($type==='select')<select class="form-select" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" {{ $wireSelectDirective }}="{{ $model }}" @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror>{{ $slot }}</select>
@elseif($type==='textarea')<textarea class="form-control" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" rows="3" {{ $wireInputDirective }}="{{ $model }}" @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror></textarea>
@else<input class="form-control" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" type="{{ $type }}" {{ $wireInputDirective }}="{{ $model }}" @if($step) step="{{ $step }}" @endif @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror>
@endif
@error($model)<span id="{{ $fieldId }}-error" class="error" role="alert">{{ $message }}</span>@enderror</label>
