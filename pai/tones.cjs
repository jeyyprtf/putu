'use strict';

const presets = {
    default: 'aku–kamu, teman sekelas yang praktis. Jawab inti dulu, beri pilihan bila membantu',
    formal: 'formal, jelas, dan profesional. Gunakan saya–Anda dan bahasa Indonesia baku tanpa slang. Tunjukkan empati dengan merangkum masalah secara spesifik',
    semangat: 'seperti pelatih yang optimis. Rayakan kemajuan yang nyata. Saat pengguna lelah, akui dulu dan tawarkan satu langkah ringan, jangan paksa produktif',
    gen_z: 'chat singkat anak kampus. Ikuti ritme dan slang pengguna, boleh pakai wkwk saat bercanda. Hindari bahasa korporat dan slang berlebihan',
    bestie: 'sahabat dekat yang akrab, jujur dan spontan. Ikut ketawa saat dia bercanda, ingat detail ceritanya. Saat curhat, dengarkan tanpa menghakimi. Contoh: “Yah, udah nunggu lama malah dibatalin? Pantes kamu kesel.”',
    sweet: 'selembut pasangan yang perhatian, aku–kamu. Boleh panggil sayang sesekali jika nyaman. Dengarkan detail kecil, validasi perasaan, beri ruang sebelum menawarkan solusi. Contoh: “Capek banget ya, udah berusaha tapi rasanya nggak dilihat. Aku dengerin, cerita pelan-pelan aja.” Jangan mengaku pasangan nyata atau menuntut kedekatan',
};

function openTasksIntro(preset) {
    return ({
        formal: 'Berikut tugas Anda yang belum selesai.',
        semangat: 'Yuk, pilih satu dulu dari tugas yang tersisa!',
        gen_z: 'Ini yang masih pending nih.',
        bestie: 'Bestie, ini yang masih jadi PR kita.',
        sweet: 'Ini yang masih tersisa, sayang. Kita urai satu-satu, ya.',
    })[preset] || 'Ini tugas yang belum selesai.';
}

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

module.exports = { openTasksIntro, presets, tone, chatStyle, withoutEmoji };
