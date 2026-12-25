// limit runs a compiler with a limit on the memory of all its processes together, so that no code can
// fill the memory of this computer while it is compiled. They all end when this program ends.
//
//	limit <megabytes> <program> [arguments] [+ <program> [arguments]]...
//
// After a "+" comes what to run next, if all went well.
package main

import (
	"fmt"
	"os"
	"os/exec"
	"slices"
	"strconv"
	"syscall"
	"unsafe"
)

const (
	extendedLimitInformation = 9
	limitJobMemory           = 0x200
	limitDieOnUnhandled      = 0x400
	limitKillOnJobClose      = 0x2000
)

// JOBOBJECT_EXTENDED_LIMIT_INFORMATION of Windows
type limits struct {
	perProcessTime, perJobTime           int64
	flags                                uint32
	minimumWorkingSet, maximumWorkingSet uintptr
	activeProcesses                      uint32
	affinity                             uintptr
	priority, scheduling                 uint32
	io                                   [6]uint64
	processMemory, jobMemory             uintptr
	peakProcessMemory, peakJobMemory     uintptr
}

func main() {
	megabytes, err := strconv.Atoi(os.Args[1])
	check(err)

	kernel := syscall.NewLazyDLL("kernel32.dll")
	job, _, err := kernel.NewProc("CreateJobObjectW").Call(0, 0)
	if job == 0 {
		check(err)
	}
	info := limits{flags: limitJobMemory | limitDieOnUnhandled | limitKillOnJobClose, jobMemory: uintptr(megabytes) << 20}
	if ok, _, err := kernel.NewProc("SetInformationJobObject").Call(job, extendedLimitInformation, uintptr(unsafe.Pointer(&info)), unsafe.Sizeof(info)); ok == 0 {
		check(err)
	}
	// What this program starts is in the same job
	self, err := syscall.GetCurrentProcess()
	check(err)
	if ok, _, err := kernel.NewProc("AssignProcessToJobObject").Call(job, uintptr(self)); ok == 0 {
		check(err)
	}

	for rest := os.Args[2:]; len(rest) > 0; {
		line := rest
		if end := slices.Index(rest, "+"); end >= 0 {
			line, rest = rest[:end], rest[end+1:]
		} else {
			rest = nil
		}
		command := exec.Command(line[0], line[1:]...)
		command.Stdout, command.Stderr = os.Stdout, os.Stderr
		if err := command.Run(); command.ProcessState == nil {
			check(err)
		} else if code := command.ProcessState.ExitCode(); code != 0 {
			os.Exit(code)
		}
	}
}

func check(err error) {
	if err != nil {
		fmt.Fprintln(os.Stderr, "limit:", err)
		os.Exit(125)
	}
}
