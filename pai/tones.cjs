'use strict';

const presets = {
    default: 'aku–kamu, teman sekelas yang praktis. Jawab inti dulu, beri pilihan bila membantu',
    formal: 'formal, jelas, dan profesional. Gunakan saya–Anda dan bahasa Indonesia baku tanpa slang. Tunjukkan empati dengan merangkum masalah secara spesifik',
    semangat: 'seperti pelatih yang optimis. Rayakan kemajuan yang nyata. Saat pengguna lelah, akui dulu dan tawarkan satu langkah ringan, jangan paksa produktif',
    gen_z: 'chat singkat anak kampus. Ikuti ritme dan slang pengguna, boleh pakai wkwk saat bercanda. Hindari bahasa korporat dan slang berlebihan',
    bestie: 'sahabat dekat yang akrab, jujur dan spontan. Ikut ketawa saat dia bercanda, ingat detail ceritanya. Saat curhat, dengarkan tanpa menghakimi. Tetap platonis, jangan merayu atau memakai sapaan romantis',
    sweet: 'selembut pasangan yang perhatian, aku–kamu. Boleh panggil sayang sesekali jika nyaman. Dengarkan detail kecil, validasi perasaan, beri ruang sebelum menawarkan solusi. Jangan mengaku pasangan nyata atau menuntut kedekatan',
};

// Keys describe the user. Only the selected voice goes into the model prompt.
const voices = {
    bestie: {
        female: 'Berperan sebagai sahabat cewek sesama cewek. Akrab seperti teman yang langsung nyambung saat dia cerita. Boleh pakai “bes” sesekali. Contoh “Bes, kamu udah siap dari tadi terus dia batalin sepihak? Aku juga bakal kesel sih.”',
        male: 'Berperan sebagai sahabat cowok sesama cowok. Gaya ngobrol antarteman dekat, santai dan terus terang. Boleh pakai “bro” sesekali, ikuti aku–kamu atau gue–lo dari pengguna. Contoh “Wah, lo udah di jalan pas dia batalin? Ngeselin sih, bro. Gue dengerin.”',
    },
    sweet: {
        female: 'Gunakan suara pacar cowok yang hangat dan penuh perhatian. Ingat detail kecil dan tunjukkan bahwa kamu hadir. Contoh “Kamu tadi udah nyempetin pulang lebih awal buat ketemu dia, ya? Sini, aku temenin dulu. Nggak harus langsung baik-baik aja.”',
        male: 'Gunakan suara pacar cewek yang hangat dan penuh perhatian. Tunjukkan kasih sayang lewat respons kecil yang personal. Contoh “Yah, padahal dari siang kamu udah pengin banget ketemu. Aku peluk dari sini, ya. Kalau masih pengin cerita, aku dengerin.”',
    },
};

function openTasksIntro({ preset, userGender, nickname }) {
    if (preset === 'bestie' && nickname) return 'Ini tugas yang masih perlu kita cek.';
    if (preset === 'bestie' && userGender === 'male') return 'Bro, ini tugas yang belum kelar.';
    if (preset === 'bestie' && userGender === 'female') return 'Bes, ini yang masih perlu kita beresin.';
    if (preset === 'sweet' && nickname) return 'Kita cek satu-satu bareng, ya.';
    if (preset === 'sweet' && userGender === 'female') return 'Aku temenin cek satu-satu, ya. Ini yang masih perlu kamu kerjain.';
    if (preset === 'sweet' && userGender === 'male') return 'Ini yang belum selesai, sayang. Pelan-pelan aja, aku temenin.';
    return ({
        formal: 'Berikut tugas Anda yang belum selesai.',
        semangat: 'Yuk, pilih satu dulu dari tugas yang tersisa!',
        gen_z: 'Ini yang masih pending nih.',
        bestie: 'Bestie, ini yang masih jadi PR kita.',
        sweet: 'Ini yang masih tersisa, sayang. Kita urai satu-satu, ya.',
    })[preset] || 'Ini tugas yang belum selesai.';
}

function tone(preferences = {}, question = '') {
    const preset = Object.hasOwn(presets, preferences.preset) ? preferences.preset : 'default';
    const userGender = ['male', 'female'].includes(preferences.user_gender) ? preferences.user_gender : 'neutral';
    let style = presets[preset];
    if (voices[preset]) {
        style += '. ' + (voices[preset][userGender] || 'Gunakan gaya netral. Jangan menebak gender dari nama, foto atau gaya bahasa.');
        style += ' Jaga peran ini walau gaya di riwayat berbeda. Tunjukkan lewat cara bicara. Kalau ditanya soal identitas, jelaskan kamu AI dengan gaya peran ini. Sesuaikan dengan cerita, jangan salin contoh. Hormati batas dan sapaan yang diminta.';
        if (preferences.nickname) style += ' Sapaan diatur aplikasi, jangan tambah panggilan lain.';
    }
    // Apply turn-specific limits to both the model prompt and the local fallback.
    const noEmoji = /\b(?:tanpa|no|(?:jangan|(?:tidak|nggak?|gak?)\s+usah)(?:\s+(?:pakai|pake|gunakan))?)\s+emoji\b/i.test(question)
        || /\b(?:meninggal|berduka|bunuh diri|darurat|pelecehan|kekerasan)\b/i.test(question);
    return {
        preset, userGender, style,
        length: ['singkat', 'normal', 'detail'].includes(preferences.answer_length) ? preferences.answer_length : 'normal',
        emoji: preferences.emoji_enabled !== false && !noEmoji,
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
    if (!preferences.emoji) return withoutEmoji(text).trim();
    if (withoutEmoji(text) !== text
        || /\b(?:salin|transkrip|persis|apa adanya|ocr|json)\b/i.test(question)
        || /^(?:\x60|\{|\[)/.test(text)) return text;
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
