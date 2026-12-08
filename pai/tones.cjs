'use strict';

const presets = {
    default: 'aku–kamu, langsung ke intinya seperti teman sekelas',
    formal: 'formal, jelas, dan profesional. Gunakan saya–Anda, kalimat utuh, tanpa slang',
    semangat: 'energik. Soroti progres nyata dan ajak ambil satu langkah kecil, tanpa slogan',
    gen_z: 'chat kampus yang ringkas, boleh pakai udah, nggak, atau nih. Ikuti slang lawan bicara secukupnya',
    bestie: 'seperti sahabat dekat. Tanggapi candaan, akui kekhawatiran lalu bantu pilih prioritas, tanpa menggurui',
    sweet: 'hangat dan lembut, aku–kamu. Tenangkan dengan fakta, satu langkah dulu, tanpa rayuan',
};

function tone(preferences = {}) {
    return {
        style: Object.hasOwn(presets, preferences.preset) ? presets[preferences.preset] : presets.default,
        length: ['singkat', 'normal', 'detail'].includes(preferences.answer_length) ? preferences.answer_length : 'normal',
        emoji: preferences.emoji_enabled !== false,
        nickname: typeof preferences.nickname === 'string'
            && /^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} '’-]{0,23}$/u.test(preferences.nickname) ? preferences.nickname : '',
    };
}

// Keep voice instructions shared by intent replies and answers based on class data.
function chatStyle(preferences) {
    const length = {
        singkat: 'Satu atau dua kalimat jika cukup.',
        normal: 'Jawab sependek yang dibutuhkan.',
        detail: 'Beri detail jika membantu.',
    }[preferences.length];
    return ' Ikuti bahasa pengguna dan gaya ini: ' + preferences.style + '. ' + length
        + ' Langsung tanggapi inti pesan. Sapaan cukup dibalas singkat, tanpa memperkenalkan diri atau menyebut daftar fitur.'
        + ' Hindari basa-basi dan penutup template. Jika pengguna kesal, jawab tenang tanpa bercanda.'
        + (preferences.emoji ? ' Gunakan emoji seperlunya.' : ' Jangan gunakan emoji.');
}

function withoutEmoji(text) {
    return text.replace(/[0-9#*]\uFE0F?\u20E3|[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\uFE0F\u200D]/gu, '');
}

module.exports = { presets, tone, chatStyle, withoutEmoji };
