// Penulis EXIF minimal untuk foto Kamera Live IMPACT.
//
// Canvas menghasilkan JPEG tanpa metadata. Modul ini menyusun segmen APP1
// (TIFF little-endian) berisi IFD0, Exif IFD, dan GPS IFD, lalu
// menyisipkannya ke JPEG. Formatnya dibaca oleh exif_read_data() di server
// (App\Services\LiveCameraPhoto) dan exif-js di halaman Mitra.

const BYTE = 1;
const ASCII = 2;
const SHORT = 3;
const LONG = 4;
const RATIONAL = 5;
const UNDEFINED = 7;

export const USER_COMMENT_PREFIX = [0x41, 0x53, 0x43, 0x49, 0x49, 0, 0, 0]; // "ASCII\0\0\0"

function asciiBytes(text, terminate = true) {
    const clean = String(text ?? '');
    const bytes = new Uint8Array(clean.length + (terminate ? 1 : 0));
    for (let i = 0; i < clean.length; i++) {
        const code = clean.charCodeAt(i);
        bytes[i] = code < 0x80 ? code : 0x3f; // '?'
    }
    return bytes;
}

function numberBytes(values, size) {
    const bytes = new Uint8Array(values.length * size);
    const view = new DataView(bytes.buffer);
    values.forEach((value, index) => {
        if (size === 2) view.setUint16(index * 2, value, true);
        else view.setUint32(index * 4, value >>> 0, true);
    });
    return bytes;
}

function rationalBytes(pairs) {
    return numberBytes(pairs.flat().map((value) => Math.max(0, Math.round(value))), 4);
}

const entry = {
    byte: (tag, values) => ({ tag, type: BYTE, count: values.length, bytes: Uint8Array.from(values) }),
    ascii: (tag, text) => {
        const bytes = asciiBytes(text);
        return { tag, type: ASCII, count: bytes.length, bytes };
    },
    short: (tag, values) => ({ tag, type: SHORT, count: values.length, bytes: numberBytes(values, 2) }),
    long: (tag, values) => ({ tag, type: LONG, count: values.length, bytes: numberBytes(values, 4) }),
    rational: (tag, pairs) => ({ tag, type: RATIONAL, count: pairs.length, bytes: rationalBytes(pairs) }),
    undefined: (tag, bytes) => ({ tag, type: UNDEFINED, count: bytes.length, bytes }),
};

function ifdSize(entries) {
    const dataSize = entries.reduce((total, item) => (
        item.bytes.length > 4 ? total + item.bytes.length + (item.bytes.length % 2) : total
    ), 0);
    return 2 + entries.length * 12 + 4 + dataSize;
}

function writeIfd(target, offset, entries) {
    const view = new DataView(target.buffer, target.byteOffset, target.byteLength);
    view.setUint16(offset, entries.length, true);
    let cursor = offset + 2;
    let dataPointer = offset + 2 + entries.length * 12 + 4;

    for (const item of entries) {
        view.setUint16(cursor, item.tag, true);
        view.setUint16(cursor + 2, item.type, true);
        view.setUint32(cursor + 4, item.count, true);
        if (item.bytes.length <= 4) {
            target.set(item.bytes, cursor + 8);
        } else {
            view.setUint32(cursor + 8, dataPointer, true);
            target.set(item.bytes, dataPointer);
            dataPointer += item.bytes.length + (item.bytes.length % 2);
        }
        cursor += 12;
    }
    view.setUint32(cursor, 0, true); // tidak ada IFD berikutnya
}

const pad = (value, length = 2) => String(value).padStart(length, '0');

/** "YYYY:MM:DD HH:MM:SS" dalam waktu lokal perangkat. */
export function exifDateTime(date) {
    return `${date.getFullYear()}:${pad(date.getMonth() + 1)}:${pad(date.getDate())} `
        + `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
}

/** Offset zona waktu perangkat, mis. "+07:00". */
export function exifOffset(date) {
    const minutes = -date.getTimezoneOffset();
    const sign = minutes >= 0 ? '+' : '-';
    const absolute = Math.abs(minutes);
    return `${sign}${pad(Math.floor(absolute / 60))}:${pad(absolute % 60)}`;
}

function toDms(decimal) {
    const absolute = Math.abs(decimal);
    const degrees = Math.floor(absolute);
    const minutesFloat = (absolute - degrees) * 60;
    const minutes = Math.floor(minutesFloat);
    const seconds = (minutesFloat - minutes) * 60;
    return [[degrees, 1], [minutes, 1], [seconds * 10000, 10000]];
}

/** Ubah JSON menjadi ASCII murni (karakter non-ASCII di-escape \uXXXX). */
export function asciiJson(value) {
    return JSON.stringify(value).replace(/[\u007f-￿]/g, (char) => `\\u${char.charCodeAt(0).toString(16).padStart(4, '0')}`);
}

/**
 * Susun segmen APP1 EXIF lengkap (termasuk marker 0xFFE1).
 *
 * @param {object} meta
 * @param {Date} meta.date              waktu shutter
 * @param {string} meta.make
 * @param {string} meta.model
 * @param {string} meta.software
 * @param {string} meta.userComment     teks ASCII (JSON metadata)
 * @param {number} meta.width
 * @param {number} meta.height
 * @param {?{latitude:number, longitude:number, accuracy:?number, timestamp:number}} meta.gps
 */
export function buildExifSegment(meta) {
    const date = meta.date;
    const dateTime = exifDateTime(date);
    const offset = exifOffset(date);

    const ifd0 = [
        entry.ascii(0x010f, meta.make),
        entry.ascii(0x0110, meta.model),
        entry.short(0x0112, [1]),
        entry.ascii(0x0131, meta.software),
        entry.ascii(0x0132, dateTime),
        entry.long(0x8769, [0]),
    ];

    const comment = asciiBytes(meta.userComment, false);
    const userComment = new Uint8Array(USER_COMMENT_PREFIX.length + comment.length);
    userComment.set(USER_COMMENT_PREFIX, 0);
    userComment.set(comment, USER_COMMENT_PREFIX.length);

    const exif = [
        entry.undefined(0x9000, asciiBytes('0232', false)),
        entry.ascii(0x9003, dateTime),
        entry.ascii(0x9004, dateTime),
        entry.ascii(0x9010, offset),
        entry.ascii(0x9011, offset),
        entry.undefined(0x9286, userComment),
        entry.long(0xa002, [meta.width]),
        entry.long(0xa003, [meta.height]),
    ];

    let gps = null;
    if (meta.gps && Number.isFinite(meta.gps.latitude) && Number.isFinite(meta.gps.longitude)) {
        const fix = new Date(meta.gps.timestamp || date.getTime());
        gps = [
            entry.byte(0x0000, [2, 3, 0, 0]),
            entry.ascii(0x0001, meta.gps.latitude >= 0 ? 'N' : 'S'),
            entry.rational(0x0002, toDms(meta.gps.latitude)),
            entry.ascii(0x0003, meta.gps.longitude >= 0 ? 'E' : 'W'),
            entry.rational(0x0004, toDms(meta.gps.longitude)),
            entry.rational(0x0007, [[fix.getUTCHours(), 1], [fix.getUTCMinutes(), 1], [fix.getUTCSeconds(), 1]]),
            entry.ascii(0x001d, `${fix.getUTCFullYear()}:${pad(fix.getUTCMonth() + 1)}:${pad(fix.getUTCDate())}`),
        ];
        if (Number.isFinite(meta.gps.accuracy)) {
            gps.push(entry.rational(0x001f, [[meta.gps.accuracy * 100, 100]]));
        }
        ifd0.push(entry.long(0x8825, [0]));
    }

    [ifd0, exif, gps].forEach((list) => list?.sort((a, b) => a.tag - b.tag));

    const ifd0Offset = 8;
    const exifOffsetValue = ifd0Offset + ifdSize(ifd0);
    const gpsOffset = exifOffsetValue + ifdSize(exif);
    ifd0.find((item) => item.tag === 0x8769).bytes = numberBytes([exifOffsetValue], 4);
    if (gps) ifd0.find((item) => item.tag === 0x8825).bytes = numberBytes([gpsOffset], 4);

    const tiffLength = gpsOffset + (gps ? ifdSize(gps) : 0);
    const tiff = new Uint8Array(tiffLength);
    tiff.set([0x49, 0x49, 0x2a, 0x00, 0x08, 0x00, 0x00, 0x00], 0); // "II", 42, IFD0 @ 8
    writeIfd(tiff, ifd0Offset, ifd0);
    writeIfd(tiff, exifOffsetValue, exif);
    if (gps) writeIfd(tiff, gpsOffset, gps);

    const segmentLength = 2 + 6 + tiff.length;
    if (segmentLength > 0xffff) {
        throw new Error('Metadata EXIF terlalu besar.');
    }
    const segment = new Uint8Array(2 + segmentLength);
    segment.set([0xff, 0xe1, segmentLength >> 8, segmentLength & 0xff], 0);
    segment.set([0x45, 0x78, 0x69, 0x66, 0x00, 0x00], 4); // "Exif\0\0"
    segment.set(tiff, 10);
    return segment;
}

/** Sisipkan segmen APP1 setelah SOI (atau setelah APP0/JFIF bila ada). */
export function insertExif(jpeg, segment) {
    if (jpeg[0] !== 0xff || jpeg[1] !== 0xd8) {
        throw new Error('Data foto bukan JPEG.');
    }
    let position = 2;
    if (jpeg[2] === 0xff && jpeg[3] === 0xe0) {
        position = 4 + ((jpeg[4] << 8) | jpeg[5]);
    }
    const output = new Uint8Array(jpeg.length + segment.length);
    output.set(jpeg.subarray(0, position), 0);
    output.set(segment, position);
    output.set(jpeg.subarray(position), position + segment.length);
    return output;
}
