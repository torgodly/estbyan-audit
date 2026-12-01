@php
    $approvedMembers = collect($beneficiaries)->filter(fn (array $member): bool => blank($member['addition_id'] ?? null));
    $additions = collect($beneficiaries)->filter(fn (array $member): bool => filled($member['addition_id'] ?? null));
    $unsentCount = $additions->where('addition_status', \App\Enums\FamilyMemberAdditionStatus::Draft->value)->count();
@endphp

<section class="space-y-5" data-family-additions>
    <div class="reg-card">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="reg-card-title">إضافة أفراد العائلة</h2>
                <p class="reg-card-subtitle !mt-1">
                    طلبك معتمد ولا يتغير. أضف فقط أفراد العائلة الذين لم تسجّلهم، وسيُراجع كل فرد على حدة.
                </p>
                @if ($referenceNumber)
                    <p class="mt-2 text-xs text-slate-400">رقم المرجع: <span class="font-bold text-slate-600" dir="ltr">{{ $referenceNumber }}</span></p>
                @endif
            </div>
            @if ($canEditFamilyAdditions && ! $showBeneficiaryForm)
                <button wire:click="toggleBeneficiaryForm" type="button" class="reg-btn-primary shrink-0 sm:!w-auto sm:min-w-[10rem]">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    إضافة فرد
                </button>
            @elseif ($showBeneficiaryForm)
                <button wire:click="toggleBeneficiaryForm" type="button" class="reg-btn-secondary shrink-0 sm:!w-auto sm:min-w-[10rem]">
                    إلغاء
                </button>
            @endif
        </div>
    </div>

    @unless ($canEditFamilyAdditions)
        <div class="reg-alert-info">
            <svg class="size-5 shrink-0 text-teal-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
            <span>تم إرسال الإضافات للمراجعة. سنعيد فتح الإضافة لك إن احتاج أحد الأفراد إلى تعديل.</span>
        </div>
    @endunless

    @if ($showBeneficiaryForm && $canEditFamilyAdditions)
        @include('livewire.registration.partials.beneficiary-form')
    @endif

    @if ($additions->isNotEmpty())
        <h3 class="px-1 text-sm font-extrabold text-navy-900">الأفراد المضافون</h3>

        @foreach ($additions as $index => $member)
            @continue($showBeneficiaryForm && $editingBeneficiaryIndex === $index)

            @php
                $rel = \App\Enums\BeneficiaryRelationship::from($member['relationship']);
                $blood = \App\Enums\BloodType::tryFrom($member['blood_type'] ?? '');
                $status = \App\Enums\FamilyMemberAdditionStatus::from($member['addition_status']);
                $photoUrl = ! empty($member['photo_path']) ? $this->beneficiaryPhotoUrl($member) : null;
            @endphp
            <article class="reg-beneficiary-card" wire:key="addition-{{ $member['addition_id'] }}-{{ $member['photo_path'] ?? 'none' }}">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h4 class="text-lg font-extrabold text-navy-900">{{ $member['full_name'] }}</h4>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <span class="reg-tag reg-tag-relation">{{ $rel->label($employeeGender) }}</span>
                            <span @class([
                                'reg-tag',
                                'bg-slate-100 text-slate-600' => $status === \App\Enums\FamilyMemberAdditionStatus::Draft,
                                'bg-sky-50 text-sky-700' => $status === \App\Enums\FamilyMemberAdditionStatus::Pending,
                                'bg-red-50 text-red-700' => $status === \App\Enums\FamilyMemberAdditionStatus::Declined,
                            ])>{{ $status->label() }}</span>
                        </div>
                    </div>
                    @if ($photoUrl)
                        <img src="{{ $photoUrl }}" alt="" class="size-14 shrink-0 rounded-2xl object-cover">
                    @else
                        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-teal-50 text-2xl">{{ $rel->icon() }}</div>
                    @endif
                </div>
                @if (filled($member['review_note'] ?? null))
                    <p class="rounded-xl bg-red-50 px-3 py-2 text-sm font-medium text-red-700">سبب الرفض: {{ $member['review_note'] }}</p>
                @endif
                <dl class="grid grid-cols-1 gap-2 text-sm text-slate-600 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-400">{{ ($member['is_libyan'] ?? true) ? 'الرقم الوطني' : 'الهوية' }}</dt>
                        <dd class="font-bold text-slate-800" dir="ltr">{{ $this->beneficiaryIdentityLabel($member) }}</dd>
                    </div>
                    @if ($member['date_of_birth'] ?? null)
                        <div><dt class="text-xs text-slate-400">تاريخ الميلاد</dt><dd class="font-bold text-slate-800">{{ $member['date_of_birth'] }}</dd></div>
                    @endif
                    <div><dt class="text-xs text-slate-400">فصيلة الدم</dt><dd class="font-bold text-slate-800">{{ $blood?->label() ?? '—' }}</dd></div>
                </dl>
                @if ($canEditFamilyAdditions && $status->isEditableByEmployee())
                    <div class="flex gap-2 border-t border-slate-100 pt-4">
                        <button wire:click="editBeneficiary({{ $index }})" type="button" wire:loading.attr="disabled" wire:target="editBeneficiary,deleteBeneficiary,saveBeneficiary,submitFamilyAdditions" class="reg-btn-secondary flex-1 !min-h-[2.75rem] text-xs">تعديل</button>
                        <button wire:click="deleteBeneficiary({{ $index }})" wire:confirm="حذف هذا الفرد؟" type="button" wire:loading.attr="disabled" wire:target="editBeneficiary,deleteBeneficiary,saveBeneficiary,submitFamilyAdditions" class="reg-btn flex-1 !min-h-[2.75rem] border border-red-200 bg-red-50 text-xs font-bold text-red-600">حذف</button>
                    </div>
                @endif
            </article>
        @endforeach
    @elseif ($canEditFamilyAdditions && ! $showBeneficiaryForm)
        <div class="reg-card border border-dashed border-slate-200 px-6 py-10 text-center">
            <h3 class="text-lg font-extrabold text-navy-900">لم تُضف أحداً بعد</h3>
            <p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-500">أضف كل فرد نسيت تسجيله مع صورته وسجله الطبي، ثم أرسل الإضافات للمراجعة.</p>
        </div>
    @endif

    @if ($approvedMembers->isNotEmpty())
        <h3 class="px-1 text-sm font-extrabold text-navy-900">أفراد العائلة المعتمدون</h3>

        @foreach ($approvedMembers as $member)
            @php
                $rel = \App\Enums\BeneficiaryRelationship::from($member['relationship']);
            @endphp
            <article class="reg-beneficiary-card opacity-80" wire:key="approved-member-{{ $member['id'] }}">
                <div class="flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <h4 class="font-extrabold text-navy-900">{{ $member['full_name'] }}</h4>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <span class="reg-tag reg-tag-relation">{{ $rel->label($employeeGender) }}</span>
                            <span class="reg-tag bg-emerald-50 text-emerald-700">معتمد</span>
                        </div>
                    </div>
                    <p class="text-sm font-bold text-slate-600" dir="ltr">{{ $this->beneficiaryIdentityLabel($member) }}</p>
                </div>
            </article>
        @endforeach
    @endif

    @error('submit')
        <p class="reg-field-error px-1" data-reg-field="submit">{{ $message }}</p>
    @enderror

    <div class="flex flex-col gap-3 sm:flex-row-reverse sm:justify-start">
        @if ($canEditFamilyAdditions && $unsentCount > 0 && ! $showBeneficiaryForm)
            <button
                wire:click="submitFamilyAdditions"
                wire:confirm="إرسال {{ $unsentCount }} من أفراد العائلة للمراجعة؟ لن تتمكن من تعديلهم أثناء المراجعة."
                type="button"
                wire:loading.attr="disabled"
                wire:target="submitFamilyAdditions,saveBeneficiary,deleteBeneficiary"
                class="reg-btn-primary sm:!w-auto sm:min-w-[14rem]"
            >
                <span wire:loading.remove wire:target="submitFamilyAdditions">إرسال الإضافات للمراجعة ({{ $unsentCount }})</span>
                <span wire:loading wire:target="submitFamilyAdditions">جاري الإرسال…</span>
            </button>
        @endif

        <button type="button" wire:click="logout" wire:loading.attr="disabled" wire:target="logout" class="reg-btn-secondary sm:!w-auto sm:min-w-[10rem]">
            تسجيل الخروج
        </button>
    </div>
</section>
