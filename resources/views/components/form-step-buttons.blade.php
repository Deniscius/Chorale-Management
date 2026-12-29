<button type="button" x-cloak x-show="step > 0" @click="go(step - 1)" class="btn btn-secondary sm:hidden">Retour</button>
<button type="button" x-cloak x-show="!last" @click="next()" class="btn sm:hidden" :class="editing ? 'btn-secondary' : 'btn-primary'">Continuer</button>
