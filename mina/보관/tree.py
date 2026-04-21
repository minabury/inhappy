import os
import re
from collections import defaultdict, deque

# ==========================
# 설정 부분: 프로젝트 경로/진입점
# ==========================

BASE_DIR = os.path.abspath(os.path.dirname(__file__))

# PHP ROOT = 이 스크립트를 위치한 폴더 (D:\htdocs\mina)
PHP_ROOT = BASE_DIR

# Python ROOT
PY_ROOT  = r"D:\work\mina"

# PHP 진입점 목록
PHP_ENTRY_POINTS = [
    os.path.join(PHP_ROOT, "youtube", "main.php"),
    os.path.join(PHP_ROOT, "main.php"),
]

# Python 진입점 목록
PY_ENTRY_POINTS = [
    os.path.join(PY_ROOT, "convert_token_embedded.py"),
]

# 스캔 제외 디렉터리
EXCLUDE_DIRS = {
    "vendor", ".git", "log", "logs", "__pycache__",
    "node_modules", ".idea", ".vscode"
}


# ==========================
# 공통 함수
# ==========================

def read_text(path):
    try:
        with open(path, "r", encoding="utf-8", errors="ignore") as f:
            return f.read()
    except:
        return ""


def walk_files(root, ext):
    count = 0
    print(f"  [{ext}] {root} 아래 파일 스캔 시작...")

    for dirpath, dirnames, filenames in os.walk(root):

        # --- vendor 폴더 완전 제외 ---
        dirnames[:] = [
            d for d in dirnames
            if d.lower() not in EXCLUDE_DIRS and
               not os.path.join(dirpath, d).lower().endswith("vendor")
        ]

        for fn in filenames:
            if fn.lower().endswith(ext):
                full = os.path.join(dirpath, fn)
                count += 1
                if count % 500 == 0:
                    print(f"    ... {count}개 발견 (마지막: {full})")
                yield full

    print(f"  [{ext}] 총 {count}개 발견 완료\n")


# ==========================
# 1) PHP 분석
# ==========================

PHP_INCLUDE_RE = re.compile(
    r"(include|include_once|require|require_once)\s*\(?\s*['\"]([^'\"]+)['\"]\s*\)?",
    re.IGNORECASE
)

PHP_PY_RE = re.compile(r"['\"]([^'\"]+\.py)['\"]")


def analyze_php_dependencies():
    print("  PHP 파일 수집 중...")
    php_files = list(walk_files(PHP_ROOT, ".php"))
    print(f"  PHP 파일 {len(php_files)}개 수집 완료")

    php_deps = defaultdict(set)
    py_from_php = set()

    for i, path in enumerate(php_files, start=1):
        src = read_text(path)
        if not src:
            continue

        # include/require
        for m in PHP_INCLUDE_RE.finditer(src):
            rel = m.group(2).strip()
            abs_path = os.path.normpath(os.path.join(os.path.dirname(path), rel))
            php_deps[path].add(abs_path)

        # 문자열 속 .py
        for m in PHP_PY_RE.finditer(src):
            py_from_php.add(m.group(1).strip())

        if i % 500 == 0:
            print(f"    PHP 분석 진행중... {i}/{len(php_files)}")

    return php_files, php_deps, py_from_php


def resolve_php_used(php_files, php_deps):
    print("\n  PHP 사용/미사용 판별 중...")

    all_files = set(map(os.path.normpath, php_files))
    deps = {os.path.normpath(k): {os.path.normpath(x) for x in v}
            for k, v in php_deps.items()}

    used = set()
    q = deque()

    for ep in PHP_ENTRY_POINTS:
        ep_norm = os.path.normpath(ep)
        if ep_norm in all_files:
            used.add(ep_norm)
            q.append(ep_norm)
        else:
            print(f"    [경고] PHP 진입점이 목록에 없음: {ep_norm}")

    while q:
        cur = q.popleft()
        for child in deps.get(cur, []):
            if child in all_files and child not in used:
                used.add(child)
                q.append(child)

    unused = sorted(all_files - used)
    used = sorted(used)

    print(f"  PHP USED {len(used)}개, UNUSED {len(unused)}개\n")
    return used, unused


# ==========================
# 2) Python 분석
# ==========================

PY_IMPORT_RE = re.compile(
    r"^\s*(?:from\s+([\w\.]+)\s+import|import\s+([\w\.]+))",
    re.MULTILINE
)


def analyze_python_dependencies():
    print("  Python 파일 수집 중...")
    py_files = list(walk_files(PY_ROOT, ".py"))
    print(f"  Python 파일 {len(py_files)}개 수집 완료")

    module_to_path = {
        os.path.splitext(os.path.basename(path))[0]: path
        for path in py_files
    }

    py_deps = defaultdict(set)

    for i, path in enumerate(py_files, start=1):
        src = read_text(path)
        if not src:
            continue

        imports = set()

        for m in PY_IMPORT_RE.finditer(src):
            name = (m.group(1) or m.group(2) or "").split(".")[0]
            if name:
                imports.add(name)

        for mod in imports:
            if mod in module_to_path:
                py_deps[path].add(module_to_path[mod])

        if i % 200 == 0:
            print(f"    Python 분석 진행중... {i}/{len(py_files)}")

    return py_files, py_deps, module_to_path


def resolve_python_used(py_files, py_deps, module_to_path, py_from_php_strings):
    print("\n  Python 사용/미사용 판별 중...")

    all_files = set(map(os.path.normpath, py_files))
    deps = {os.path.normpath(k): {os.path.normpath(x) for x in v}
            for k, v in py_deps.items()}

    used = set()
    q = deque()

    # 명시된 진입점
    for ep in PY_ENTRY_POINTS:
        ep_norm = os.path.normpath(ep)
        if ep_norm in all_files:
            used.add(ep_norm)
            q.append(ep_norm)
        else:
            print(f"    [경고] Python 진입점 없음: {ep_norm}")

    # PHP에서 발견된 .py → 모듈 매핑
    for py_path in py_from_php_strings:
        mod = os.path.splitext(os.path.basename(py_path))[0]
        if mod in module_to_path:
            real = os.path.normpath(module_to_path[mod])
            if real not in used:
                used.add(real)
                q.append(real)

    # BFS
    while q:
        cur = q.popleft()
        for child in deps.get(cur, []):
            if child not in used:
                used.add(child)
                q.append(child)

    unused = sorted(all_files - used)
    used = sorted(used)

    print(f"  Python USED {len(used)}개, UNUSED {len(unused)}개\n")
    return used, unused


# ==========================
# 메인
# ==========================

def main():
    print("=== PHP 분석 시작 ===")
    php_files, php_deps, py_from_php = analyze_php_dependencies()
    php_used, php_unused = resolve_php_used(php_files, php_deps)

    print("\n[PHP 사용 중 목록]")
    for p in php_used:
        print("  USED :", p)

    print("\n[PHP 미사용 후보 목록]")
    for p in php_unused:
        print("  UNUSED:", p)

    print("\n[PHP 코드에서 발견한 .py 문자열]")
    for s in sorted(py_from_php):
        print("  PY_STRING:", s)

    print("\n=== Python 분석 시작 ===")
    py_files, py_deps, module_to_path = analyze_python_dependencies()
    py_used, py_unused = resolve_python_used(py_files, py_deps, module_to_path, py_from_php)

    print("\n[Python 사용 중 목록]")
    for p in py_used:
        print("  USED :", p)

    print("\n[Python 미사용 후보 목록]")
    for p in py_unused:
        print("  UNUSED:", p)


if __name__ == "__main__":
    main()
