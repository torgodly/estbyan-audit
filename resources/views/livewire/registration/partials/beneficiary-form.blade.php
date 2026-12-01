@php
    $beneficiaryMedicalQuestions = [
        ['prop' => 'beneficiaryHasTumor', 'ar' => 'هل يعاني من أورام؟'],
        ['prop' => 'beneficiaryHasSurgeryHistory', 'ar' => 'هل خضع لعمليات جراحية سابقة؟'],
        ['prop' => 'beneficiaryUsesMedicalDevices', 'ar' => 'هل يستخدم أجهزة أو مستلزمات طبية؟'],
        ['prop' => 'beneficiaryHospitalizedRecently', 'ar' => 'هل أُدخل المستشفى خلال الـ 12 شهراً الماضية؟'],
        ['prop' => 'beneficiaryTraveledForTreatment', 'ar' => 'هل سبق السفر للعلاج بالخارج؟'],
    ];
@endphp

<div class="reg-card border-2 border-dashed border-teal-200 bg-teal-50/20">
    <div class="mb-4 flex items-center justify-between gap-3">
        <h3 class="text-sm font-extrabold text-teal-800">{{ $editingBeneficiaryIndex !== null ? 'تعديل مستفيد' : 'مستفيد جديد' }}</h3>
        @if (count($beneficiaries) === 0)
            <button wire:click="toggleBeneficiaryForm" type="button" class="text-xs font-bold text-slate-500 hover:text-slate-700">إلغاء</button>
        @endif
    </div>
    <div class="space-y-4">
        <div>
            <label class="reg-label">الاسم الكامل <span class="reg-required">*</span></label>
            <input
                wire:model.blur="beneficiaryName"
                type="text"
                data-reg-field="beneficiaryName"
                @class(['reg-input', 'reg-input-invalid' => $errors->has('beneficiaryName')])
                x-on:input="$el.value = $el.value.replace(/[0-9٠-٩]/g, '')"
            >
            <p class="mt-1 text-xs text-slate-400">{{ \App\Support\PersonName::HINT }}</p>
            @error('beneficiaryName') <p class="reg-field-error">{{ $message }}</p> @enderror
        </div>
        <div class="reg-grid-2">
            <div>
                <label class="reg-label">القرابة</label>
                <select wire:model.live="beneficiaryRelationship" data-reg-field="beneficiaryRelationship" @class(['reg-select', 'reg-input-invalid' => $errors->has('beneficiaryRelationship')])>
                    @foreach ($this->beneficiaryRelationshipOptions() as $relationship)
                        @php
                            $relationshipSelectable = $relationship->canAdd(
                                $beneficiaries,
                                $editingBeneficiaryIndex,
                                $employeeGender,
                            );
                        @endphp
                        <option
                            value="{{ $relationship->value }}"
                            @disabled(! $relationshipSelectable)
                        >
                            {{ $relationship->label($employeeGender) }}
                        </option>
                    @endforeach
                </select>
                @error('beneficiaryRelationship') <p class="reg-field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="reg-label">فصيلة الدم</label>
                <select wire:model.live="beneficiaryBloodType" data-reg-field="beneficiaryBloodType" @class(['reg-select', 'reg-input-invalid' => $errors->has('beneficiaryBloodType')])>
                    @foreach (\App\Enums\BloodType::cases() as $blood)
                        <option value="{{ $blood->value }}">{{ $blood->label() }}</option>
                    @endforeach
                </select>
                @error('beneficiaryBloodType') <p class="reg-field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        @php
            $allowsNonLibyan = $this->beneficiaryRelationshipAllowsNonLibyan();
            $forcedNonLibyanChild = $this->currentBeneficiaryMustBeNonLibyan();
            $isLibyanBeneficiary = $this->beneficiaryIsLibyanForCurrentRelationship();
        @endphp

        @if ($allowsNonLibyan)
            <div>
                <label class="reg-label">هل المستفيد ليبي؟ <span class="reg-required">*</span></label>
                @if ($forcedNonLibyanChild)
                    <div class="reg-segment" role="group" aria-label="هل المستفيد ليبي">
                        <button type="button" disabled class="reg-segment-btn text-slate-500">نعم — ليبي / ليبية</button>
                        <button type="button" class="reg-segment-btn reg-segment-btn-no" aria-pressed="true">لا — غير ليبي / غير ليبية</button>
                    </div>
                    <p class="mt-1 text-xs font-medium text-amber-700">لأن الزوج غير ليبي، يجب تسجيل الأبناء كغير ليبيين باستخدام جواز السفر</p>
                @else
                    <div class="reg-segment" role="group" aria-label="هل المستفيد ليبي">
                        <button
                            type="button"
                            wire:click="$set('beneficiaryIsLibyan', true)"
                            @class(['reg-segment-btn', 'reg-segment-btn-yes' => $beneficiaryIsLibyan])
                            aria-pressed="{{ $beneficiaryIsLibyan ? 'true' : 'false' }}"
                        >
                            نعم — ليبي / ليبية
                        </button>
                        <button
                            type="button"
                            wire:click="$set('beneficiaryIsLibyan', false)"
                            @class(['reg-segment-btn', 'reg-segment-btn-no' => ! $beneficiaryIsLibyan])
                            aria-pressed="{{ $beneficiaryIsLibyan ? 'false' : 'true' }}"
                        >
                            لا — غير ليبي / غير ليبية
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-slate-400">
                        @if ($employeeGender === \App\Enums\Gender::Male)
                            الزوجة والأم فقط يمكن أن تكونا غير ليبيتين، ويُستخدم جواز السفر بدل الرقم الوطني
                        @else
                            الزوج والأم يمكن أن يكونا غير ليبيين — وإذا كان الزوج غير ليبي فالأبناء أيضاً غير ليبيين
                        @endif
                    </p>
                @endif
                @error('beneficiaryIsLibyan') <p class="reg-field-error" data-reg-field="beneficiaryIsLibyan">{{ $message }}</p> @enderror
            </div>
        @endif

        <div class="reg-grid-2">
            @if ($isLibyanBeneficiary)
                <div>
                    <label class="reg-label">الرقم الوطني <span class="reg-required">*</span></label>
                    <input
                        wire:model.blur="beneficiaryNationalId"
                        type="text"
                        inputmode="numeric"
                        maxlength="12"
                        data-reg-field="beneficiaryNationalId"
                        @class(['reg-input', 'reg-input-invalid' => $errors->has('beneficiaryNationalId')])
                        placeholder="120020129499"
                        dir="ltr"
                    >
                    <p class="mt-1 text-xs text-slate-400">12 رقماً — يبدأ بـ 1 للذكر أو 2 للأنثى</p>
                    @error('beneficiaryNationalId') <p class="reg-field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="reg-label">تاريخ الميلاد <span class="reg-required">*</span></label>
                    <input
                        wire:model.blur="beneficiaryDateOfBirth"
                        type="date"
                        @class(['reg-input', 'reg-input-invalid' => $errors->has('beneficiaryDateOfBirth')])
                    >
                    @error('beneficiaryDateOfBirth') <p class="reg-field-error">{{ $message }}</p> @enderror
                </div>
            @else
                <div>
                    <label class="reg-label">بلد الجنسية <span class="reg-required">*</span></label>
                    <x-reg-searchable-select
                        wire:model.live="beneficiaryNationality"
                        :options="$nationalities"
                        placeholder="— اختر الجنسية —"
                        search-placeholder="ابحث عن الجنسية..."
                        @class(['reg-input-invalid' => $errors->has('beneficiaryNationality')])
                    />
                    @error('beneficiaryNationality') <p class="reg-field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="reg-label">رقم جواز السفر <span class="reg-required">*</span></label>
                    <input
                        wire:model.blur="beneficiaryPassportNumber"
                        type="text"
                        @class(['reg-input', 'reg-input-invalid' => $errors->has('beneficiaryPassportNumber')])
                        placeholder="A12345678"
                        dir="ltr"
                        maxlength="40"
                    >
                    @error('beneficiaryPassportNumber') <p class="reg-field-error">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        @unless ($isLibyanBeneficiary)
            <div>
                <label class="reg-label">تاريخ الميلاد <span class="reg-required">*</span></label>
                <input
                    wire:model.blur="beneficiaryDateOfBirth"
                    type="date"
                    @class(['reg-input', 'reg-input-invalid' => $errors->has('beneficiaryDateOfBirth')])
                >
                @error('beneficiaryDateOfBirth') <p class="reg-field-error">{{ $message }}</p> @enderror
            </div>
        @endunless

        <div>
            <label class="reg-label">صورة المستفيد <span class="reg-required">*</span></label>
            <x-reg-photo-requirements title-id="beneficiary-photo-requirements" :show-children="true" class="mt-2 mb-4" />
            @php
                $beneficiaryPhotoPreview = $this->temporaryUploadPreviewUrl($beneficiaryPhoto);
                $beneficiaryHasPhoto = (bool) ($beneficiaryPhotoPreview || $beneficiaryExistingPhotoPath);
            @endphp
            <label
                data-reg-field="beneficiaryPhoto"
                @class([
                    'reg-photo-dropzone',
                    'reg-photo-dropzone-filled' => $beneficiaryHasPhoto,
                    'reg-photo-dropzone-invalid' => $errors->has('beneficiaryPhoto'),
                ])
            >
                @if ($beneficiaryPhotoPreview)
                    <div class="reg-photo-dropzone-frame">
                        <img src="{{ $beneficiaryPhotoPreview }}" alt="معاينة صورة المستفيد" class="size-full object-cover">
                        <span class="reg-photo-badge">معاينة جديدة</span>
                    </div>
                @elseif ($beneficiaryExistingPhotoPath && $editingBeneficiaryIndex !== null)
                    <div class="reg-photo-dropzone-frame">
                        <img src="{{ $this->beneficiaryPhotoUrl($beneficiaries[$editingBeneficiaryIndex] ?? null) }}" alt="صورة المستفيد" class="size-full object-cover">
                        <span class="reg-photo-badge">محفوظة</span>
                    </div>
                @else
                    <div class="reg-photo-dropzone-icon" aria-hidden="true">
                        <svg class="size-8" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3.75 21h16.5A2.25 2.25 0 0 0 22.5 18.75V5.25A2.25 2.25 0 0 0 20.25 3H3.75A2.25 2.25 0 0 0 1.5 5.25v13.5A2.25 2.25 0 0 0 3.75 21Z"/></svg>
                    </div>
                @endif

                <div class="reg-photo-dropzone-copy">
                    <p class="reg-photo-dropzone-title">
                        <span wire:loading.remove wire:target="beneficiaryPhoto">
                            {{ $beneficiaryHasPhoto ? 'تم اختيار صورة المستفيد' : 'اضغط هنا لاختيار الصورة الشخصية' }}
                        </span>
                        <span wire:loading wire:target="beneficiaryPhoto">جاري رفع الصورة…</span>
                    </p>
                    <p class="reg-photo-dropzone-hint">{{ \App\Support\RegistrationUploads::sizeHint() }} — الوجه واضح على خلفية بيضاء</p>
                    <span class="reg-photo-dropzone-cta">
                        {{ $beneficiaryHasPhoto ? 'تغيير الصورة' : 'اختيار صورة' }}
                    </span>
                </div>

                <x-reg-photo-input property="beneficiaryPhoto" label="صورة المستفيد" />
            </label>
            @error('beneficiaryPhoto') <p class="reg-field-error mt-2">{{ $message }}</p> @enderror
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <h4 class="mb-3 text-sm font-extrabold text-navy-900">السجل الطبي للمستفيد</h4>
            <div class="space-y-3">
                <x-reg-medical-question
                    question="هل يعاني من أمراض مزمنة؟"
                    property="beneficiaryHasChronicConditions"
                    :value="$beneficiaryHasChronicConditions"
                >
                    @if ($beneficiaryHasChronicConditions)
                        <div class="reg-medical-expand" wire:transition>
                            <p class="reg-medical-expand-title">حدد الأمراض المزمنة:</p>
                            <div class="reg-chronic-grid">
                                @foreach ($chronicConditionOptions as $key => $label)
                                    <label class="reg-chronic-option" wire:key="beneficiary-chronic-{{ $key }}">
                                        <input
                                            wire:model.live="beneficiaryChronicConditions"
                                            type="checkbox"
                                            value="{{ $key }}"
                                            class="reg-chronic-checkbox"
                                        >
                                        <span class="reg-chronic-label">{{ $label }}</span>
                                        <span class="reg-chronic-check" aria-hidden="true">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('beneficiaryChronicConditions') <p class="reg-field-error mt-3">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </x-reg-medical-question>

                @foreach ($beneficiaryMedicalQuestions as $q)
                    <x-reg-medical-question
                        :question="$q['ar']"
                        :property="$q['prop']"
                        :value="$this->{$q['prop']}"
                    />
                @endforeach
            </div>
        </div>

        @include('livewire.registration.partials.validation-summary', ['compact' => true])

        <button
            wire:click="saveBeneficiary"
            type="button"
            wire:loading.attr="disabled"
            wire:target="saveBeneficiary,beneficiaryPhoto"
            class="reg-btn-primary sm:!w-auto sm:min-w-[10rem]"
        >
            <span wire:loading.remove wire:target="saveBeneficiary">
                {{ $editingBeneficiaryIndex !== null ? 'تحديث' : 'حفظ المستفيد' }}
            </span>
            <span wire:loading wire:target="saveBeneficiary" class="inline-flex items-center gap-2">
                <svg class="size-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                جاري الحفظ...
            </span>
        </button>
    </div>
</div>
