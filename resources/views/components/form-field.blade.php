@props(['label','model','type'=>'text','step'=>null,'wide'=>false,'live'=>false])
@php($fieldId='field-'.str_replace('.','-',$model))
<label @class(['wide'=>$wide]) for="{{ $fieldId }}"><span id="{{ $fieldId }}-label">{{ $label }}</span>
@if($type==='select')<select class="form-select" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" @if($live) wire:model.live="{{ $model }}" @else wire:model="{{ $model }}" @endif @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror>{{ $slot }}</select>
@elseif($type==='textarea')<textarea class="form-control" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" rows="3" wire:model="{{ $model }}" @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror></textarea>
@else<input class="form-control" id="{{ $fieldId }}" aria-labelledby="{{ $fieldId }}-label" type="{{ $type }}" wire:model="{{ $model }}" @if($step) step="{{ $step }}" @endif @error($model) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @enderror>
@endif
@error($model)<span id="{{ $fieldId }}-error" class="error" role="alert">{{ $message }}</span>@enderror</label>
