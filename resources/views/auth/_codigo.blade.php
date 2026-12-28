        <label class="field">
            <span class="field-label">Código de 6 números</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-mail"/></svg>
                <input type="text" class="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="7" data-falta="Escribe el código del correo."
                       placeholder="000000" autofocus required @error('codigo') aria-invalid="true" @enderror>
            </span>
            @error('codigo') <small class="field-error">{{ $message }}</small> @enderror
        </label>
