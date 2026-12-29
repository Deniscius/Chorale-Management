<div class="form-progress sm:hidden" x-cloak x-show="titles.length > 1">
    <p role="status" class="text-sm text-slate-700">Étape <span x-text="step + 1"></span> sur <span x-text="titles.length"></span></p>
    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200" aria-hidden="true"><div class="h-full bg-choir-700" :style="`width:${(step + 1) / titles.length * 100}%`"></div></div>
</div>
