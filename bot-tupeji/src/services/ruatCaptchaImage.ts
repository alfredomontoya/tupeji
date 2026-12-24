import zlib from "node:zlib";

const PNG_SIGNATURE = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
const CRC_TABLE = (() => {
  const table = new Uint32Array(256);
  for (let n = 0; n < 256; n++) {
    let c = n;
    for (let k = 0; k < 8; k++) c = (c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
    table[n] = c >>> 0;
  }
  return table;
})();

function crc32(buf: Buffer): number {
  let c = 0xffffffff;
  for (const byte of buf) c = CRC_TABLE[(c ^ byte) & 0xff] ^ (c >>> 8);
  return (c ^ 0xffffffff) >>> 0;
}

function chunk(type: string, data: Buffer): Buffer {
  const len = Buffer.alloc(4);
  len.writeUInt32BE(data.length, 0);
  const typeAndData = Buffer.concat([Buffer.from(type, "ascii"), data]);
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(typeAndData), 0);
  return Buffer.concat([len, typeAndData, crc]);
}

function paeth(a: number, b: number, c: number): number {
  const p = a + b - c;
  const pa = Math.abs(p - a);
  const pb = Math.abs(p - b);
  const pc = Math.abs(p - c);
  return pa <= pb && pa <= pc ? a : pb <= pc ? b : c;
}

/**
 * Escala sin pérdida un PNG 8-bit RGB/RGBA sin entrelazar (formato de CaptchaServlet)
 * para que Telegram no destruya los caracteres al re-comprimir una imagen de 140x30.
 */
export function upscaleCaptchaPng(buffer: Buffer, factor = 4): Buffer {
  try {
    if (factor < 2 || !buffer.subarray(0, 8).equals(PNG_SIGNATURE)) return buffer;
    let offset = 8;
    let width = 0;
    let height = 0;
    let bitDepth = 0;
    let colorType = 0;
    let interlace = 0;
    const idat: Buffer[] = [];

    while (offset + 12 <= buffer.length) {
      const length = buffer.readUInt32BE(offset);
      const type = buffer.toString("ascii", offset + 4, offset + 8);
      const data = buffer.subarray(offset + 8, offset + 8 + length);
      if (type === "IHDR") {
        width = data.readUInt32BE(0);
        height = data.readUInt32BE(4);
        bitDepth = data[8];
        colorType = data[9];
        interlace = data[12];
      } else if (type === "IDAT") {
        idat.push(data);
      } else if (type === "IEND") {
        break;
      }
      offset += 12 + length;
    }

    const bpp = colorType === 2 ? 3 : colorType === 6 ? 4 : 0;
    if (bitDepth !== 8 || bpp === 0 || interlace !== 0 || width === 0 || height === 0) return buffer;

    const raw = zlib.inflateSync(Buffer.concat(idat));
    const stride = width * bpp;
    const pixels = Buffer.allocUnsafe(height * stride);
    let src = 0;
    for (let y = 0; y < height; y++) {
      const filter = raw[src++];
      for (let x = 0; x < stride; x++) {
        const value = raw[src++];
        const left = x >= bpp ? pixels[y * stride + x - bpp] : 0;
        const up = y > 0 ? pixels[(y - 1) * stride + x] : 0;
        const upperLeft = y > 0 && x >= bpp ? pixels[(y - 1) * stride + x - bpp] : 0;
        let reconstructed = value;
        if (filter === 1) reconstructed = (value + left) & 0xff;
        else if (filter === 2) reconstructed = (value + up) & 0xff;
        else if (filter === 3) reconstructed = (value + ((left + up) >> 1)) & 0xff;
        else if (filter === 4) reconstructed = (value + paeth(left, up, upperLeft)) & 0xff;
        else if (filter !== 0) return buffer;
        pixels[y * stride + x] = reconstructed;
      }
    }

    const outWidth = width * factor;
    const outHeight = height * factor;
    const outStride = outWidth * bpp;
    const scaledRaw = Buffer.allocUnsafe(outHeight * (outStride + 1));
    for (let y = 0; y < height; y++) {
      const row = Buffer.allocUnsafe(outStride);
      for (let x = 0; x < width; x++) {
        const pixel = pixels.subarray(y * stride + x * bpp, y * stride + (x + 1) * bpp);
        for (let f = 0; f < factor; f++) pixel.copy(row, (x * factor + f) * bpp);
      }
      for (let f = 0; f < factor; f++) {
        const dest = (y * factor + f) * (outStride + 1);
        scaledRaw[dest] = 0;
        row.copy(scaledRaw, dest + 1);
      }
    }

    const ihdr = Buffer.alloc(13);
    ihdr.writeUInt32BE(outWidth, 0);
    ihdr.writeUInt32BE(outHeight, 4);
    ihdr[8] = 8;
    ihdr[9] = colorType;
    return Buffer.concat([
      PNG_SIGNATURE,
      chunk("IHDR", ihdr),
      chunk("IDAT", zlib.deflateSync(scaledRaw, { level: 9 })),
      chunk("IEND", Buffer.alloc(0)),
    ]);
  } catch {
    return buffer;
  }
}
