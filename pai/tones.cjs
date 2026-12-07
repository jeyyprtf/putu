'use strict';

const presets = {
    default: 'ramah, langsung, dan natural',
    formal: 'formal, jelas, dan profesional',
    semangat: 'energik dan suportif, tanpa seruan berlebihan',
    gen_z: 'santai dengan bahasa sehari-hari, tanpa slang yang dipaksakan',
    bestie: 'akrab seperti teman dan suportif, hormati batas pribadi',
    sweet: 'hangat, lembut, dan perhatian, tanpa bersikap romantis',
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

function withoutEmoji(text) {
    return text.replace(/[0-9#*]\uFE0F?\u20E3|[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\uFE0F\u200D]/gu, '');
}

module.exports = { presets, tone, withoutEmoji };
