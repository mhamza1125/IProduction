"""Move an MP4's index (moov box) in front of the media data so browsers can start
playing before the whole file arrives. Lossless: only box order and chunk offsets
change. Usage: python tools/mp4_faststart.py file.mp4 [more.mp4 ...] (rewrites in place)."""
import struct
import sys

CONTAINERS = {b'moov', b'trak', b'mdia', b'minf', b'stbl', b'edts', b'udta', b'dinf'}


def boxes(d, start, end):
    i = start
    while i + 8 <= end:
        size, kind = struct.unpack('>I4s', d[i:i + 8])
        header = 8
        if size == 1:
            size = struct.unpack('>Q', d[i + 8:i + 16])[0]
            header = 16
        elif size == 0:
            size = end - i
        yield kind, i, i + header, i + size
        i += size


def shift_offsets(moov, delta):
    """Add delta to every chunk offset (stco / co64) inside a moov box."""
    def walk(start, end):
        for kind, _, body, stop in boxes(moov, start, end):
            if kind in CONTAINERS:
                walk(body, stop)
            elif kind == b'stco':
                count = struct.unpack('>I', moov[body + 4:body + 8])[0]
                for n in range(count):
                    p = body + 8 + n * 4
                    value = struct.unpack('>I', moov[p:p + 4])[0] + delta
                    if value > 0xFFFFFFFF:
                        raise SystemExit('offset too large for stco; file not changed')
                    moov[p:p + 4] = struct.pack('>I', value)
            elif kind == b'co64':
                count = struct.unpack('>I', moov[body + 4:body + 8])[0]
                for n in range(count):
                    p = body + 8 + n * 8
                    moov[p:p + 8] = struct.pack('>Q', struct.unpack('>Q', moov[p:p + 8])[0] + delta)
    walk(0, len(moov))


def faststart(path):
    d = open(path, 'rb').read()
    top = list(boxes(d, 0, len(d)))
    kinds = [k for k, *_ in top]
    if b'moov' not in kinds or b'mdat' not in kinds:
        print(path, ': not a plain MP4, skipped')
        return
    if kinds.index(b'moov') < kinds.index(b'mdat'):
        print(path, ': already fast-start')
        return
    if kinds.count(b'moov') != 1 or kinds.count(b'mdat') != 1:
        raise SystemExit(path + ': unexpected box layout, not changed')
    moov_box = next(b for b in top if b[0] == b'moov')
    moov = bytearray(d[moov_box[1]:moov_box[3]])
    shift_offsets(moov, len(moov))  # everything after ftyp moves down by the moov's size

    out = bytearray()
    placed = False
    for kind, start, _, stop in top:
        if kind == b'moov':
            continue
        if not placed and kind not in (b'ftyp',):
            out += moov
            placed = True
        out += d[start:stop]
    if len(out) != len(d):
        raise SystemExit(path + ': size mismatch, not changed')
    open(path, 'wb').write(out)
    print(path, ': moov moved to the front')


if __name__ == '__main__':
    for p in sys.argv[1:]:
        faststart(p)
