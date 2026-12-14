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
        preset: Object.hasOwn(presets, preferences.preset) ? preferences.preset : 'default',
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
        + (preferences.emoji ? ' Pakai satu emoji yang sesuai dengan suasana pesan. Hindari emoji saat berduka, situasi darurat, atau menyalin teks persis.' : ' Jangan gunakan emoji.');
}

function withoutEmoji(text) {
    return text.replace(/[0-9#*]\uFE0F?\u20E3|(?![©®™](?!\uFE0F))[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\uFE0F\u200D]/gu, '');
}

// Lists and many short answers never go through a model. Style the final reply once.
function styleReply(text, preferences, question, intent, turn) {
    if (!preferences.emoji || /\b(?:tanpa|jangan(?: pakai| pake| gunakan)?|no)\s+emoji\b/i.test(question)
        || /\b(?:meninggal|berduka|bunuh diri|darurat|pelecehan|kekerasan)\b/i.test(question)) {
        return withoutEmoji(text).trim();
    }
    if (/[\p{Extended_Pictographic}\p{Regional_Indicator}]|[0-9#*]\uFE0F?\u20E3/u.test(text)
        || /\b(?:salin|transkrip|persis|apa adanya|ocr|json)\b/i.test(question)
        || /^(?:\d+\. |\x60)/.test(text)) return text;
    const icons = {
        jadwal: '📅', tugas: '📚', prioritas: '⏳', progres: '📊', pengumuman: '📢', briefing: '🗓️', image: '🔎',
    };
    const friendly = {
        default: ['😊','🙂','✨'], formal: ['📌','💡'], bestie: ['🫶','✨','🙌'],
        gen_z: ['✨','🤙','🙌'], semangat: ['💪','🔥','🌟'], sweet: ['🤍','🫶','💕'],
    }[preferences.preset];
    const listening = /\b(?:capek|galau|sedih|lelah|cerita|curhat|didengerin|kesepian|patah hati|kecewa|cemas|khawatir|takut|kesel)\b/i.test(question);
    const icon = icons[intent] || (listening ? (preferences.preset === 'sweet' ? '🤍' : '🫂') : friendly[turn % friendly.length]);
    return text.replace(/^[^\n]+/, line => line.trimEnd() + ' ' + icon);
}

module.exports = { styleReply, openTasksIntro, presets, tone, chatStyle, withoutEmoji };
