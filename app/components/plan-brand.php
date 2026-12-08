<?php
function plan_brand(string $id, bool $trial, bool $compact = false): void
{
    ?>
    <div class="relative isolate overflow-hidden bg-[#151412] px-5 text-white <?= $compact ? 'py-3' : 'py-5' ?>">
        <?php if (!$trial): ?>
        <svg aria-hidden="true" viewBox="0 0 240 180" class="pointer-events-none absolute right-0 top-1/2 -z-10 h-32 -translate-y-1/2" fill="none">
            <defs>
                <radialGradient id="glow-<?= e($id) ?>">
                    <stop stop-color="#bef264" stop-opacity=".5"/><stop offset="1" stop-color="#84cc16" stop-opacity="0"/>
                </radialGradient>
            </defs>
            <circle cx="136" cy="90" r="110" fill="url(#glow-<?= e($id) ?>)"/>
            <?php for ($i = 0; $i < 12; $i++): ?>
                <ellipse cx="140" cy="90" rx="84" ry="32" transform="rotate(<?= -52 + 5 * $i ?> 140 90)" stroke="#d9f99d" stroke-opacity=".38" stroke-width=".7"/>
            <?php endfor; ?>
            <path fill="#ecfccb" d="M140 57Q143 87 173 90Q143 93 140 123Q137 93 107 90Q137 87 140 57"/>
        </svg>
        <?php else: ?>
            <span aria-hidden="true" class="absolute right-[-29px] top-[13px] w-28 rotate-45 bg-stone-700 py-1 text-center text-[10px] font-bold tracking-widest">TRIAL</span>
        <?php endif; ?>
        <?php if (!$compact): ?>
            <p class="mb-2 text-[10px] font-semibold uppercase tracking-[.16em] text-lime-200">Paket kelas</p>
        <?php endif; ?>
        <h3 id="<?= e($id) ?>" class="<?= $compact ? 'text-xl' : 'text-3xl' ?> font-bold tracking-tight">
            putu<span class="text-lime-300">.</span>
            <?php if ($trial): ?>Trial<?php else: ?><span class="font-medium italic text-lime-300">Plus</span><?php endif; ?>
        </h3>
    </div>
    <?php
}
