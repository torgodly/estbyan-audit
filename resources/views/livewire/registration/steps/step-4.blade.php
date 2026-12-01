<section class="space-y-5">
    <div class="reg-card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="reg-card-title">المستفيدون</h2>
                <p class="reg-card-subtitle !mt-1">
                    @if ($maritalStatus === 'married')
                        @if ($employeeGender === \App\Enums\Gender::Male)
                            أضف المستفيدين المشمولين: حتى 4 زوجات، وأبناء، وأب واحد، وأم واحدة
                        @else
                            أضف المستفيدين المشمولين: زوج واحد، وأبناء، وأب واحد، وأم واحدة
                        @endif
                    @else
                        أضف الوالدين المشمولين: أب واحد وأم واحدة
                    @endif
                </p>
            </div>
            @if (count($beneficiaries) > 0 && ! $showBeneficiaryForm && $this->canAddMoreBeneficiaries())
                <button wire:click="toggleBeneficiaryForm" type="button" class="reg-btn-primary shrink-0 sm:!w-auto sm:min-w-[10rem]">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    إضافة مستفيد
                </button>
            @elseif ($showBeneficiaryForm && count($beneficiaries) > 0)
                <button wire:click="toggleBeneficiaryForm" type="button" class="reg-btn-secondary shrink-0 sm:!w-auto sm:min-w-[10rem]">
                    إلغاء
                </button>
            @endif
        </div>
    </div>

    @if ($showBeneficiaryForm)
        @include('livewire.registration.partials.beneficiary-form')
    @endif

    @if (count($beneficiaries) > 0)
        @foreach ($beneficiaries as $index => $beneficiary)
            @continue($showBeneficiaryForm && $editingBeneficiaryIndex === $index)

            @php
                $rel = \App\Enums\BeneficiaryRelationship::from($beneficiary['relationship']);
                $blood = \App\Enums\BloodType::from($beneficiary['blood_type']);
            @endphp
            <article class="reg-beneficiary-card" wire:key="beneficiary-{{ $index }}">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h4 class="text-lg font-extrabold text-navy-900">{{ $beneficiary['full_name'] }}</h4>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <span class="reg-tag reg-tag-relation">{{ $rel->label($employeeGender) }}</span>
                            @if ($beneficiary['has_chronic_conditions'] ?? $beneficiary['has_chronic_condition'] ?? false)
                                <span class="reg-tag reg-tag-chronic">مرض مزمن</span>
                            @endif
                        </div>
                    </div>
                    @if (! empty($beneficiary['photo_path']) && $this->beneficiaryPhotoUrl($beneficiary))
                        <img src="{{ $this->beneficiaryPhotoUrl($beneficiary) }}" alt="" class="size-14 shrink-0 rounded-2xl object-cover">
                    @else
                        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-teal-50 text-2xl">{{ $rel->icon() }}</div>
                    @endif
                </div>
                <dl class="grid grid-cols-1 gap-2 text-sm text-slate-600 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-400">
                            {{ ($beneficiary['is_libyan'] ?? true) ? 'الرقم الوطني' : 'الهوية' }}
                        </dt>
                        <dd class="font-bold text-slate-800" @if ($beneficiary['is_libyan'] ?? true) dir="ltr" @endif>
                            {{ $this->beneficiaryIdentityLabel($beneficiary) }}
                        </dd>
                    </div>
                    @if ($beneficiary['date_of_birth'] ?? null)
                        <div><dt class="text-xs text-slate-400">تاريخ الميلاد</dt><dd class="font-bold text-slate-800">{{ $beneficiary['date_of_birth'] }}</dd></div>
                    @endif
                    <div><dt class="text-xs text-slate-400">فصيلة الدم</dt><dd class="font-bold text-slate-800">{{ $blood->label() }}</dd></div>
                </dl>
                <div class="flex gap-2 border-t border-slate-100 pt-4">
                    <button wire:click="editBeneficiary({{ $index }})" type="button" wire:loading.attr="disabled" wire:target="editBeneficiary,deleteBeneficiary,saveBeneficiary" class="reg-btn-secondary flex-1 !min-h-[2.75rem] text-xs">تعديل</button>
                    <button wire:click="deleteBeneficiary({{ $index }})" wire:confirm="حذف هذا المستفيد؟" type="button" wire:loading.attr="disabled" wire:target="editBeneficiary,deleteBeneficiary,saveBeneficiary" class="reg-btn flex-1 !min-h-[2.75rem] border border-red-200 bg-red-50 text-xs font-bold text-red-600">حذف</button>
                </div>
            </article>
        @endforeach
    @elseif (! $showBeneficiaryForm)
        <div class="reg-card overflow-hidden border border-dashed border-slate-200 bg-gradient-to-b from-slate-50 to-white px-6 py-12 text-center">
            <div class="mx-auto mb-5 flex size-16 items-center justify-center rounded-3xl bg-teal-50 text-teal-600 shadow-sm ring-1 ring-teal-100">
                <svg class="size-8" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z"/></svg>
            </div>
            <h3 class="text-lg font-extrabold text-navy-900">لا يوجد مستفيدون بعد</h3>
            <p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
                @if ($maritalStatus === 'married')
                    يمكنك إضافة {{ $spouseLabel }} والأبناء والوالدين، مع صورة وسجل طبي لكل مستفيد.
                @else
                    يمكنك إضافة الأب والأم، مع صورة وسجل طبي لكل مستفيد.
                @endif
            </p>
            <button wire:click="toggleBeneficiaryForm" type="button" class="reg-btn-primary mx-auto mt-6 sm:!w-auto sm:min-w-[12rem]">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                إضافة مستفيد
            </button>
        </div>
    @endif
</section>

@error('beneficiaries')
    <p class="reg-field-error px-1" data-reg-field="beneficiaries">{{ $message }}</p>
@enderror

@include('livewire.registration.partials.actions', [
    'primaryAction' => 'continueFromBeneficiaries',
    'primaryLabel' => 'متابعة للمستندات',
    'primaryTarget' => 'continueFromBeneficiaries',
    'loadingLabel' => 'جاري المتابعة...',
])
